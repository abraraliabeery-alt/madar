<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeTranslation;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * HR for contracting companies: employee files with iqama / work-permit
 * tracking, daily attendance per project site, labour cost per project,
 * monthly payroll with a bank transfer file, and end-of-service.
 */
class FacilityHrController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function ownEmployee(Employee $employee): void
    {
        abort_unless($employee->facility_id === $this->facility()->id, 404);
    }

    private function projects($facility)
    {
        return Product::where('facility_id', $facility->id)
            ->projects()
            ->with('translations')
            ->latest()
            ->get();
    }

    // ------------------------------------------------------------------ employees

    public function index(Request $request)
    {
        $facility = $this->facility();
        $soon = now()->addDays(Employee::EXPIRY_WARNING_DAYS)->toDateString();

        $cfFields = \App\Support\CustomFields::fields('employee', $facility->id);
        $query = Employee::where('facility_id', $facility->id)
            ->with(['translations', 'project.translations'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status), fn ($q) => $q->where('status', '!=', 'terminated'))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->boolean('expiring'), fn ($q) => $q->where(fn ($w) => $w
                ->whereDate('id_expiry', '<=', $soon)
                ->orWhereDate('work_permit_expiry', '<=', $soon)
                ->orWhereDate('passport_expiry', '<=', $soon)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('translations', fn ($t) => $t->where('name', 'like', '%' . $request->search . '%'))
                ->orWhere('id_number', 'like', '%' . $request->search . '%')
                ->orWhere('employee_number', 'like', '%' . $request->search . '%')));
        \App\Support\CustomFields::applyFilters($query, 'employee', $cfFields, (array) $request->input('cff'));
        $employees = $query->orderBy('id_expiry')->paginate(25)->withQueryString();
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('employee', $employees->pluck('id'), $facility->id);

        $all = Employee::where('facility_id', $facility->id)->active()->get();
        $stats = [
            'active' => $all->count(),
            'expiring' => $all->filter(fn ($e) => count($e->expiringDocuments()) > 0)->count(),
            'expired' => $all->filter(fn ($e) => collect($e->expiringDocuments())->contains(fn ($d) => $d['days'] < 0))->count(),
            'payroll' => $all->sum(fn ($e) => $e->monthly_total),
            'unassigned' => $all->whereNull('product_id')->count(),
        ];

        $projects = $this->projects($facility);

        return view('facility.hr.employees.index', compact('employees', 'stats', 'projects', 'cfFields', 'cfColumns', 'cfValues'));
    }

    public function create()
    {
        $facility = $this->facility();
        $employee = new Employee(['status' => 'active', 'id_type' => 'iqama', 'contract_type' => 'limited']);
        $projects = $this->projects($facility);

        $teamUsers = $this->facility()->users()->orderBy('name')->get(['users.id', 'users.name', 'users.phone_number']);

        return view('facility.hr.employees.form', compact('employee', 'projects', 'teamUsers'));
    }

    private function rules(): array
    {
        return [
            'translations' => 'required|array|min:1',
            'translations.*.locale' => 'required|string|in:' . implode(',', array_keys(config('locales.available'))) . '|distinct',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.job_title' => 'nullable|string|max:255',
            'translations.*.notes' => 'nullable|string|max:2000',
            'employee_number' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:30',
            'nationality' => 'nullable|string|size:2',
            'id_type' => 'required|in:iqama,national_id',
            'id_number' => 'nullable|string|max:30',
            'id_expiry' => 'nullable|date',
            'work_permit_number' => 'nullable|string|max:30',
            'work_permit_expiry' => 'nullable|date',
            'passport_number' => 'nullable|string|max:30',
            'passport_expiry' => 'nullable|date',
            'hire_date' => 'nullable|date',
            'gosi_registration_date' => 'nullable|date',
            'gosi_law' => 'nullable|in:legacy,new',
            'contract_end_date' => 'nullable|date',
            'contract_type' => 'required|in:limited,unlimited',
            'basic_salary' => 'required|numeric|min:0',
            'housing_allowance' => 'nullable|numeric|min:0',
            'transport_allowance' => 'nullable|numeric|min:0',
            'other_allowance' => 'nullable|numeric|min:0',
            'bank_name' => 'nullable|string|max:100',
            'iban' => ['nullable', 'string', 'max:34', 'regex:/^SA\d{22}$/i'],
            'status' => 'required|in:active,on_leave,terminated',
            'termination_date' => 'nullable|date',
            'product_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
        ];
    }

    private function save(Request $request, Employee $employee)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules());
        \App\Support\CustomFields::validate($request, 'employee', $facility->id);
        abort_unless(collect($data['translations'])->contains(fn ($t) => filled($t['name'] ?? null)), 422, __('اسم الموظف مطلوب'));

        $base = collect($data)->except('translations')->all();
        foreach (['housing_allowance', 'transport_allowance', 'other_allowance'] as $k) {
            $base[$k] = $base[$k] ?? 0;
        }
        $base['iban'] = isset($base['iban']) ? strtoupper(str_replace(' ', '', $base['iban'])) : null;
        $base['nationality'] = isset($base['nationality']) ? strtoupper($base['nationality']) : null;
        $base['product_id'] = Product::where('facility_id', $facility->id)->projects()->whereKey($request->product_id)->value('id');
        $base['user_id'] = $request->filled('user_id') ? $facility->users()->whereKey($request->user_id)->value('users.id') : null;
        $base['facility_id'] = $facility->id;

        DB::transaction(function () use ($employee, $base, $data, $facility, $request) {
            $employee->fill($base)->save();

            // Every employee is a system user: auto-create the linked login account
            // (no facility role → default-deny lands them in their own workspace).
            if (blank($employee->user_id)) {
                $name = collect($data['translations'])->first(fn ($t) => filled($t['name'] ?? null))['name'] ?? 'Employee';
                $user = \App\Models\User::create([
                    'name' => $name,
                    'email' => 'emp' . $employee->id . '.f' . $facility->id . '@aqar.internal',
                    'phone_number' => $employee->phone,
                    'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(24)),
                    'primary_role' => 'facility_user',
                    'is_active' => true,
                ]);
                $facility->users()->attach($user->id);
                $employee->user_id = $user->id;
                $employee->save();
            }

            foreach ($data['translations'] as $t) {
                if (blank($t['name'] ?? null)) {
                    $employee->translations()->where('locale', $t['locale'])->delete();
                    continue;
                }
                EmployeeTranslation::updateOrCreate(
                    ['employee_id' => $employee->id, 'locale' => $t['locale']],
                    ['name' => $t['name'], 'job_title' => $t['job_title'] ?? null, 'notes' => $t['notes'] ?? null]
                );
            }
            \App\Support\CustomFields::save($employee, $request->input('cf'));
        });

        return $employee;
    }

    public function store(Request $request)
    {
        $employee = $this->save($request, new Employee());

        return redirect()->route('facility.hr.employees.show', $employee)->with('success', __('تم حفظ ملف الموظف'));
    }

    public function storeAdvance(Request $request, Employee $employee)
    {
        $this->ownEmployee($employee);
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'monthly_deduction' => 'required|numeric|min:1',
            'reason' => 'nullable|string|max:500',
        ]);
        $advance = \App\Models\EmployeeAdvance::create([
            'employee_id' => $employee->id,
            'facility_id' => $employee->facility_id,
            'amount' => $data['amount'],
            'monthly_deduction' => min((float) $data['monthly_deduction'], (float) $data['amount']),
            'remaining' => $data['amount'],
            'reason' => $data['reason'] ?? null,
            'granted_at' => now()->toDateString(),
        ]);
        // The advance is money paid out: Dr employee advances / Cr bank (recovered from the payroll)
        app(\App\Services\PayrollAccountingService::class)->postAdvance($advance);

        return back()->with('success', __('تم تسجيل السلفة — ستخصم تلقائيا من الرواتب القادمة'));
    }

    public function show(Employee $employee)
    {
        $this->ownEmployee($employee);
        $employee->load(['translations', 'project.translations']);

        $monthStart = now()->startOfMonth();
        $attendance = $employee->attendances()->where('date', '>=', $monthStart)->get();
        $monthSummary = collect(EmployeeAttendance::STATUSES)->mapWithKeys(fn ($s) => [$s => $attendance->where('status', $s)->count()]);

        $costByProject = EmployeeAttendance::where('employee_id', $employee->id)
            ->where('status', 'present')
            ->whereNotNull('product_id')
            ->selectRaw('product_id, count(*) as days')
            ->groupBy('product_id')
            ->with('project.translations')
            ->get();

        $eos = [
            'termination' => $employee->endOfService(null, 'termination'),
            'resignation' => $employee->endOfService(null, 'resignation'),
        ];

        $advances = \App\Models\EmployeeAdvance::where('employee_id', $employee->id)->latest()->get();

        return view('facility.hr.employees.show', compact('employee', 'monthSummary', 'costByProject', 'eos', 'advances'));
    }

    public function edit(Employee $employee)
    {
        $this->ownEmployee($employee);
        $employee->load('translations');
        $projects = $this->projects($this->facility());

        $teamUsers = $this->facility()->users()->orderBy('name')->get(['users.id', 'users.name', 'users.phone_number']);

        return view('facility.hr.employees.form', compact('employee', 'projects', 'teamUsers'));
    }

    public function update(Request $request, Employee $employee)
    {
        $this->ownEmployee($employee);
        $this->save($request, $employee);

        return redirect()->route('facility.hr.employees.show', $employee)->with('success', __('تم حفظ ملف الموظف'));
    }

    // ------------------------------------------------------------------ attendance

    /** Daily attendance sheet, optionally for one project site. */
    public function attendance(Request $request)
    {
        $facility = $this->facility();
        $date = Carbon::parse($request->input('date', now()->toDateString()))->toDateString();
        $projectId = $request->input('product_id');

        $employees = Employee::where('facility_id', $facility->id)
            ->where('status', '!=', 'terminated')
            ->when($projectId, fn ($q) => $q->where('product_id', $projectId))
            ->with(['translations', 'project.translations'])
            ->get()
            ->sortBy('name');

        $records = EmployeeAttendance::where('facility_id', $facility->id)
            ->whereDate('date', $date)
            ->get()
            ->keyBy('employee_id');

        $projects = $this->projects($facility);

        return view('facility.hr.attendance', compact('employees', 'records', 'projects', 'date', 'projectId'));
    }

    public function saveAttendance(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.status' => 'required|in:' . implode(',', EmployeeAttendance::STATUSES),
            'rows.*.product_id' => 'nullable|integer',
            'rows.*.hours' => 'nullable|numeric|min:0|max:24',
            'rows.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
        ]);

        $own = Employee::where('facility_id', $facility->id)->whereIn('id', array_keys($data['rows']))->pluck('id')->flip();
        $projectIds = Product::where('facility_id', $facility->id)->projects()->pluck('id')->flip();

        foreach ($data['rows'] as $employeeId => $row) {
            if (!isset($own[$employeeId])) {
                continue;
            }
            $pid = isset($row['product_id'], $projectIds[$row['product_id']]) ? (int) $row['product_id'] : null;
            EmployeeAttendance::updateOrCreate(
                ['employee_id' => $employeeId, 'date' => $data['date']],
                [
                    'facility_id' => $facility->id,
                    'product_id' => $row['status'] === 'present' ? $pid : null,
                    'status' => $row['status'],
                    'hours' => $row['status'] === 'present' ? ($row['hours'] ?? null) : null,
                    'overtime_hours' => $row['status'] === 'present' ? ($row['overtime_hours'] ?? 0) : 0,
                ]
            );
        }

        return redirect()->route('facility.hr.attendance', ['date' => $data['date'], 'product_id' => $request->input('filter_product_id')])
            ->with('success', __('تم حفظ الحضور'));
    }

    // ------------------------------------------------------------------ payroll

    public function payroll()
    {
        $facility = $this->facility();
        $runs = PayrollRun::where('facility_id', $facility->id)->withCount('items')->orderByDesc('period')->get();

        return view('facility.hr.payroll.index', compact('runs'));
    }

    /** Build (or rebuild, while still a draft) the payroll for a month from salaries and attendance. */
    public function generatePayroll(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $start = Carbon::createFromFormat('Y-m-d', $data['period'] . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $run = PayrollRun::firstOrNew(['facility_id' => $facility->id, 'period' => $data['period']]);
        abort_if($run->exists && $run->status !== 'draft', 422, __('المسير معتمد ولا يمكن إعادة احتسابه'));

        DB::transaction(function () use ($run, $facility, $start, $end) {
            $run->fill(['status' => 'draft', 'created_by' => Auth::id()])->save();
            $run->items()->delete();

            // Rebuilding a draft must first undo the advance deductions it previously
            // applied, otherwise every regeneration would consume instalments again.
            foreach ((array) ($run->advance_deductions ?? []) as $advId => $amt) {
                if ($adv = \App\Models\EmployeeAdvance::find($advId)) {
                    $adv->remaining = round((float) $adv->remaining + (float) $amt, 2);
                    if ($adv->status === 'settled' && $adv->remaining > 0) {
                        $adv->status = 'active';
                    }
                    $adv->save();
                }
            }
            $advanceMap = [];

            $employees = Employee::where('facility_id', $facility->id)
                ->where(fn ($q) => $q->where('status', '!=', 'terminated')->orWhereDate('termination_date', '>=', $start))
                ->get();

            $att = EmployeeAttendance::where('facility_id', $facility->id)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->get()
                ->groupBy('employee_id');

            $gross = $deductions = $net = 0;
            foreach ($employees as $e) {
                $rows = $att->get($e->id, collect());
                $absent = $rows->where('status', 'absent')->count();
                $allowances = (float) $e->housing_allowance + (float) $e->transport_allowance + (float) $e->other_allowance;
                // Overtime at 150% of the basic hourly wage (basic / 30 days / 8 hours), per Saudi Labor Law Art. 107
                $overtime = round((float) $rows->sum('overtime_hours') * ((float) $e->basic_salary / 30 / 8) * 1.5, 2);
                // Partial month: prorate when hired or terminated mid-period
                $daysInMonth = (int) $start->daysInMonth;
                $effStart = $e->hire_date && $e->hire_date->gt($start) ? $e->hire_date->copy() : $start->copy();
                $effEnd = $e->termination_date && $e->termination_date->lt($end) ? $e->termination_date->copy() : $end->copy();
                $activeDays = $effEnd->gte($effStart) ? (int) round($effStart->copy()->startOfDay()->diffInDays($effEnd->copy()->startOfDay())) + 1 : 0;
                $ratio = $daysInMonth > 0 ? min(1, $activeDays / $daysInMonth) : 0;
                $basicMonth = round((float) $e->basic_salary * $ratio, 2);
                $allowances = round($allowances * $ratio, 2);
                $absenceDeduction = round($absent * $e->daily_cost, 2);
                // GOSI on (basic + housing), capped, at the rates in force for this payroll month
                // (legacy vs 2024-law Saudis, non-Saudis hazards only — see config/gosi.php)
                [$gosi, $gosiEmployer] = \App\Services\PayrollAccountingService::gosi($e, $basicMonth, round((float) $e->housing_allowance * $ratio, 2), $start);
                // Advances: deduct the monthly instalment (capped at the remaining balance)
                $advanceDeduction = 0.0;
                foreach (\App\Models\EmployeeAdvance::where('employee_id', $e->id)->where('status', 'active')->lockForUpdate()->get() as $adv) {
                    $part = round(min((float) $adv->monthly_deduction, (float) $adv->remaining), 2);
                    if ($part <= 0) { continue; }
                    $advanceDeduction += $part;
                    $adv->remaining = round((float) $adv->remaining - $part, 2);
                    if ($adv->remaining <= 0) { $adv->status = 'settled'; $adv->remaining = 0; }
                    $adv->save();
                    $advanceMap[$adv->id] = round(($advanceMap[$adv->id] ?? 0) + $part, 2);
                }
                $advanceDeduction = round($advanceDeduction, 2);
                $itemNet = round($basicMonth + $allowances + $overtime - $absenceDeduction - $gosi - $advanceDeduction, 2);

                PayrollItem::create([
                    'payroll_run_id' => $run->id,
                    'employee_id' => $e->id,
                    'basic_salary' => $basicMonth,
                    'allowances' => $allowances,
                    'overtime' => $overtime,
                    'absent_days' => $absent,
                    'absence_deduction' => $absenceDeduction,
                    'other_deductions' => round($gosi + $advanceDeduction, 2),
                    'net_salary' => max(0, $itemNet),
                    'gosi_employee' => $gosi,
                    'gosi_employer' => $gosiEmployer,
                    'advance_deduction' => $advanceDeduction,
                    'cost_center_id' => \App\Services\PayrollAccountingService::costCenterFor($e),
                ]);

                $gross += $basicMonth + $allowances + $overtime;
                $deductions += $absenceDeduction + $gosi + $advanceDeduction;
                $net += max(0, $itemNet);
            }

            $run->update(['total_gross' => $gross, 'total_deductions' => $deductions, 'total_net' => $net, 'advance_deductions' => $advanceMap ?: null]);
        });

        return redirect()->route('facility.hr.payroll.show', $run)->with('success', __('تم احتساب المسير'));
    }

    public function showPayroll(PayrollRun $run)
    {
        abort_unless($run->facility_id === $this->facility()->id, 404);
        $run->load(['items.employee.translations']);

        return view('facility.hr.payroll.show', compact('run'));
    }

    public function payrollStatus(Request $request, PayrollRun $run)
    {
        abort_unless($run->facility_id === $this->facility()->id, 404);
        $request->validate(['status' => 'required|in:approved,paid']);
        if (!in_array($run->status, ['approved', 'paid'], true)
            && ($held = \App\Support\ApprovalChain::gate('payroll', (float) $run->total_net, $run, 'payroll.status', ['run' => $run->id], ['status' => $request->status], __('مسير') . ' ' . $run->period))) {
            return $held;
        }
        $wasPaid = $run->status === 'paid';
        $run->update(['status' => $request->status]);

        // Paying the payroll books the labour cost: Dr labour cost / Cr bank (once)
        // One balanced journal by cost centre: salaries, employer GOSI, GOSI payable, advances, bank
        if ($request->status === 'paid' && !$wasPaid && (float) $run->total_net > 0) {
            app(\App\Services\PayrollAccountingService::class)->postPayroll($run);
        }

        return back()->with('success', __('تم تحديث حالة المسير'));
    }

    /** CSV for the bank's bulk salary transfer: name, IBAN, bank, amount, ID number. */
    public function payrollBankFile(PayrollRun $run)
    {
        abort_unless($run->facility_id === $this->facility()->id, 404);
        $run->load(['items.employee.translations']);

        $filename = 'payroll-' . $run->period . '.csv';

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Arabic names
            fputcsv($out, ['Employee Name', 'Employee Number', 'ID Number', 'Bank', 'IBAN', 'Basic', 'Allowances', 'Deductions', 'Net Amount']);
            foreach ($run->items as $item) {
                $e = $item->employee;
                fputcsv($out, [
                    $e?->name, $e?->employee_number, $e?->id_number, $e?->bank_name, $e?->iban,
                    number_format((float) $item->basic_salary, 2, '.', ''),
                    number_format((float) $item->allowances + (float) $item->overtime, 2, '.', ''),
                    number_format((float) $item->absence_deduction + (float) $item->other_deductions, 2, '.', ''),
                    number_format((float) $item->net_salary, 2, '.', ''),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

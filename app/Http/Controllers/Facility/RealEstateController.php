<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ReLoan;
use App\Models\ReProject;
use App\Models\ReSale;
use App\Services\RealEstateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** التطوير العقاري: المشاريع والوحدات والتكاليف، عقود البيع والتحصيل، حساب ضمان وافي، القروض، وضريبة التصرفات العقارية. */
class RealEstateController extends Controller
{
    public function __construct(private RealEstateService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function ownProject(ReProject $project): ReProject
    {
        abort_unless((int) $project->facility_id === (int) $this->facility()->id, 404);

        return $project;
    }

    private function ownSale(ReSale $sale): ReSale
    {
        abort_unless((int) $sale->facility_id === (int) $this->facility()->id, 404);

        return $sale;
    }

    /** Run a service call; a broken business rule comes back as a message. */
    private function attempt(callable $fn, string|\Closure $success)
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', is_string($success) ? $success : $success());
    }

    public function index()
    {
        $facility = $this->facility();
        RealEstateService::ensureAccounts($facility->id);
        $rows = $this->svc->portfolio($facility->id);
        $loans = ReLoan::with('project.product.translations')->where('facility_id', $facility->id)->latest('start_date')->get();

        // Projects of the company (top of a tree) not yet registered for development: one can be registered as it is
        $existingProjects = \App\Models\Product::where('facility_id', $facility->id)->whereNull('parent_id')
            ->whereNotIn('id', ReProject::where('facility_id', $facility->id)->pluck('product_id'))
            ->with('translations')->latest('id')->get();

        $warrantyYears = \App\Support\DevelopmentUnits::warrantyYears($facility->id);

        return view('facility.accounting.real-estate.index', compact('rows', 'loans', 'existingProjects', 'warrantyYears'));
    }

    public function warranty(Request $request)
    {
        $data = $request->validate([
            'structure_years' => 'required|integer|min:0|max:30',
            'finishes_years' => 'required|integer|min:0|max:30',
        ]);
        \App\Support\DevelopmentUnits::saveWarrantyYears($this->facility()->id, (int) $data['structure_years'], (int) $data['finishes_years']);

        return back()->with('success', __('تم حفظ مدد الضمان'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('re_projects', 'code')->where('facility_id', $facility->id)],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $facility->id)->whereNull('parent_id')],
            'name' => 'nullable|string|max:255',
            'city_id' => 'nullable|exists:cities,id',
            'description' => 'nullable|string|max:2000',
            'land_area' => 'nullable|numeric|min:0',
            'estimated_total_cost' => 'nullable|numeric|min:0',
            'expected_completion' => 'nullable|date',
            'revenue_method' => 'nullable|in:point_in_time,over_time',
            'allocation_basis' => 'nullable|in:area,value',
            'is_off_plan' => 'nullable|boolean',
            'wafi_license_number' => 'nullable|required_if:is_off_plan,1|string|max:60',
            'wafi_license_date' => 'nullable|date',
            'escrow_bank' => 'nullable|string|max:100',
            'escrow_iban' => ['nullable', 'string', 'regex:/^SA\d{22}$/'],
            'escrow_retention_percent' => 'nullable|numeric|min:0|max:100',
            'consultant_name' => 'nullable|string|max:150',
        ] + \App\Support\Translations::rules(['title', 'description'], false), ['escrow_iban.regex' => __('الآيبان السعودي يبدأ بـ SA ويتبعه 22 رقما'), 'wafi_license_number.required_if' => __('البيع على الخارطة يتطلب رقم ترخيص وافي')]);
        $data = $this->mainTexts($data);
        if (empty($data['product_id']) && blank($data['name'] ?? null)) {
            return back()->withInput()->withErrors(['translations' => __('أدخل اسم المشروع أو اختر مشروعا قائما')]);
        }
        try {
            $project = DB::transaction(function () use ($facility, $data, $request) {
                $project = $this->svc->createProject($facility->id, $data);
                $this->syncTitles($project, $request);

                return $project;
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.real-estate.show', $project)->with('success', __('تم إنشاء المشروع'));
    }

    public function show(ReProject $project)
    {
        $this->ownProject($project)->load('product.translations', 'product.attributes');
        $units = $project->units()->with(['sale', 'unitProduct.translations', 'unitProduct.attributes'])->get()->sortBy(fn ($u) => $u->label, SORT_NATURAL)->values();
        // One tree load gives every unit its place (building / floor...) without a query per unit and level
        if ($project->product) {
            $treeNodes = \App\Support\ProjectTree::nodes($project->product);
            \App\Models\ReUnit::primePlacements($units, $treeNodes);
        }
        $projectAttributes = \App\Services\RealEstateCatalog::values($project->product);
        $sales = $project->sales()->with(['unit.unitProduct.translations', 'installments', 'buyer'])->latest('sale_date')->get();
        $costs = $project->costs()->latest('entry_date')->get();
        $balances = [
            'land' => $this->svc->inventoryBalance($project, RealEstateService::LAND[0]),
            'wip' => $this->svc->inventoryBalance($project, RealEstateService::WIP[0]),
            'finished' => $this->svc->inventoryBalance($project, RealEstateService::FINISHED[0]),
            'total_cost' => $this->svc->totalCost($project),
            'measured' => $this->svc->measuredCompletion($project),
        ];
        $profitability = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.view')
            && \App\Support\FacilityAccess::canSeeProject(auth()->user(), $project->product_id)
            ? $this->svc->profitability($project, $units, $balances['total_cost']) : null;
        $escrow = $project->is_off_plan ? $this->svc->escrowStatement($project) : null;
        $withdrawals = $project->withdrawals()->latest('withdrawal_date')->get();

        // Where new units may go: the project or any node of its tree that may hold a sellable level
        $placements = \App\Support\ProjectTree::placementsForUnits($project->product, $treeNodes ?? null);

        // Opened from a lead: the sale form starts with the buyer and the unit the lead asked about
        $lead = request()->filled('lead_id') ? \App\Models\Lead::where('facility_id', $project->facility_id)->find(request('lead_id')) : null;
        $preselectUnit = (int) request('unit', $lead?->product_id);

        return view('facility.accounting.real-estate.show', compact('project', 'units', 'sales', 'costs', 'profitability', 'balances', 'escrow', 'withdrawals', 'projectAttributes', 'placements', 'lead', 'preselectUnit'));
    }

    public function update(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'land_area' => 'nullable|numeric|min:0',
            'expected_completion' => 'nullable|date',
            'wafi_license_number' => 'nullable|string|max:60',
            'wafi_license_date' => 'nullable|date',
            'escrow_bank' => 'nullable|string|max:100',
            'escrow_iban' => ['nullable', 'string', 'regex:/^SA\d{22}$/'],
            'consultant_name' => 'nullable|string|max:150',
        ] + \App\Support\Translations::rules(['title', 'description']), ['escrow_iban.regex' => __('الآيبان السعودي يبدأ بـ SA ويتبعه 22 رقما')]);
        $data = $this->mainTexts($data);
        if (blank($data['name'] ?? null)) {
            return back()->withInput()->withErrors(['translations' => __('أدخل الاسم في ترجمة واحدة على الأقل')]);
        }

        return $this->attempt(fn () => DB::transaction(function () use ($project, $data, $request) {
            $this->svc->updateDetails($project, $data);
            $this->syncTitles($project, $request);
        }), __('تم حفظ بيانات المشروع'));
    }

    /** The project's name and description from the translations component: the Arabic card, else the first one filled. */
    private function mainTexts(array $data): array
    {
        $rows = collect($data['translations'] ?? []);
        unset($data['translations']);
        $main = $rows->first(fn ($r) => ($r['locale'] ?? null) === 'ar' && filled($r['title'] ?? null)) ?? $rows->first(fn ($r) => filled($r['title'] ?? null));
        if ($main) {
            $data['name'] = $main['title'];
            $data['description'] = $main['description'] ?? null;
        }

        return $data;
    }

    /** Each language keeps its own name and description on the project's product (instead of one text copied to every language). */
    private function syncTitles(ReProject $project, Request $request): void
    {
        $rows = array_values(array_filter((array) $request->input('translations', []), fn ($r) => filled($r['title'] ?? null)));
        if ($rows && $project->product) {
            \App\Support\Translations::sync($project->product, $rows, ['title', 'description']);
        }
    }

    public function units(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'units' => 'required|array|min:1',
            // Where the units go in the project tree (the project or any node of it); checked again by the service
            'parent_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $project->facility_id)],
            'units.*.parent_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $project->facility_id)],
            // Older clients: a building name becomes a node of the tree
            'units.*.building' => 'nullable|string|max:60',
            'units.*.floor' => 'nullable|string|max:10',
            'units.*.unit_number' => 'nullable|string|max:30',
            'units.*.unit_type' => 'nullable|in:residential,commercial,land,office',
            'units.*.area' => 'nullable|numeric|min:0',
            'units.*.price' => 'nullable|numeric|min:0',
        ]);
        $rows = array_values(array_filter($data['units'], fn ($u) => filled($u['unit_number'] ?? null)));
        $n = 0;

        return $this->attempt(function () use ($project, $rows, $data, &$n) {
            $n = $this->svc->addUnits($project, $rows, isset($data['parent_id']) ? (int) $data['parent_id'] : null);
        }, __('تمت إضافة الوحدات') . ' (' . count($rows) . ')');
    }

    public function prices(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'method' => 'required|in:per_m2,percent',
            'value' => 'required|numeric',
            'parent_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $project->facility_id)],
        ]);
        $n = 0;

        return $this->attempt(function () use ($project, $data, &$n) {
            $n = $this->svc->repriceUnits($project, $data['method'], (float) $data['value'], isset($data['parent_id']) ? (int) $data['parent_id'] : null);
        }, function () use (&$n) { return __('تم تحديث أسعار الوحدات المتاحة') . ' (' . $n . ')'; });
    }

    public function cost(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'cost_type' => 'required|in:land,development,other',
            'amount' => 'required|numeric|min:0.01',
            'entry_date' => 'required|date',
            'credit_account' => 'required|in:2100,1200,1100,3100',
            'description' => 'nullable|string|max:255',
        ]);

        return $this->attempt(fn () => $this->svc->addCost($project, $data['cost_type'], (float) $data['amount'], $data['entry_date'], $data['credit_account'], $data['description'] ?? null),
            __('تمت رسملة التكلفة على المشروع'));
    }

    public function stage(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate(['action' => 'required|in:start,progress,complete,allocate', 'date' => 'required|date', 'percent' => 'nullable|numeric|min:0|max:100']);

        return $this->attempt(function () use ($project, $data) {
            match ($data['action']) {
                'start' => $this->svc->startConstruction($project, $data['date']),
                'progress' => $this->svc->recognizeProgress($project, $data['date'], isset($data['percent']) ? (float) $data['percent'] : null),
                'complete' => $this->svc->complete($project, $data['date']),
                'allocate' => $this->svc->allocate($project),
            };
        }, __('تم التنفيذ'));
    }

    public function storeSale(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'unit_id' => ['required', Rule::exists('re_units', 'unit_product_id')->where('product_id', $project->product_id)],
            'buyer_user_id' => 'nullable|exists:users,id',
            'buyer_name' => 'required|string|max:255',
            'buyer_id_number' => ['nullable', 'regex:/^[12]\d{9}$/'],
            'buyer_phone' => 'nullable|string|max:30',
            'buyer_is_citizen' => 'nullable|boolean',
            'first_home' => 'nullable|boolean',
            'sale_date' => 'required|date',
            'price' => 'nullable|numeric|min:1',
            'down_payment' => 'nullable|numeric|min:0',
            'installments_count' => 'nullable|integer|min:1|max:240',
            'every_months' => 'nullable|integer|min:1|max:24',
            'plan_type' => 'nullable|in:monthly,milestones',
            'milestones' => 'nullable|array|max:20',
            'milestones.*.percent' => 'nullable|numeric|min:0|max:100',
            'milestones.*.due_date' => 'nullable|date|required_with:milestones.*.percent',
            'milestones.*.at_percent' => 'nullable|numeric|min:0|max:100',
            'rett_borne_by' => 'required|in:buyer,seller',
            'reserve_only' => 'nullable|boolean',
            'lead_id' => ['nullable', 'integer', Rule::exists('leads', 'id')->where('facility_id', $project->facility_id)],
        ], ['buyer_id_number.regex' => __('رقم الهوية أو الإقامة 10 أرقام يبدأ بـ 1 أو 2')]);
        $data['buyer_is_citizen'] = (bool) ($data['buyer_is_citizen'] ?? false);
        $data['first_home'] = (bool) ($data['first_home'] ?? false);
        if (($data['plan_type'] ?? 'monthly') !== 'milestones') {
            unset($data['milestones']);
        }
        \App\Support\CustomFields::validate($request, 're_sale', $project->facility_id);

        return $this->attempt(function () use ($project, $data, $request) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($project, $data, $request) {
                $sale = $this->svc->createSale($project, $data);
                \App\Support\CustomFields::save($sale, $request->input('cf'));
                // The lead that bought is closed as won
                if (!empty($data['lead_id'])) {
                    \App\Models\Lead::whereKey($data['lead_id'])->update(['stage' => \App\Models\Lead::STAGE_WON]);
                }
            });
        }, __('تم تسجيل عقد البيع'));
    }

    public function confirm(ReSale $sale)
    {
        $this->ownSale($sale);

        return $this->attempt(fn () => $this->svc->confirm($sale), __('تم توقيع العقد'));
    }

    public function collect(Request $request, ReSale $sale)
    {
        $this->ownSale($sale);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'kind' => 'required|in:price,rett',
            'account' => 'nullable|string|max:20',
            'reference' => 'nullable|string|max:100',
        ]);

        return $this->attempt(fn () => $this->svc->collect($sale, (float) $data['amount'], $data['date'], $data['kind'], ($data['account'] ?? null) ?: null, $data['reference'] ?? null),
            __('تم تسجيل التحصيل'));
    }

    public function payRett(Request $request, ReSale $sale)
    {
        $this->ownSale($sale);
        $data = $request->validate(['date' => 'required|date']);

        return $this->attempt(fn () => $this->svc->payRett($sale, $data['date']), __('تم سداد ضريبة التصرفات العقارية'));
    }

    public function handover(Request $request, ReSale $sale)
    {
        $this->ownSale($sale);
        $data = $request->validate(['date' => 'required|date']);

        return $this->attempt(fn () => $this->svc->handOver($sale, $data['date']), __('تم تسليم الوحدة وإثبات الإيراد'));
    }

    public function cancel(Request $request, ReSale $sale)
    {
        $this->ownSale($sale);
        $data = $request->validate([
            'date' => 'required|date',
            'reason' => 'required|string|max:255',
            'forfeit' => 'nullable|numeric|min:0',
        ]);

        return $this->attempt(fn () => $this->svc->cancelSale($sale, $data['date'], (float) ($data['forfeit'] ?? 0), $data['reason']),
            __('تم إلغاء العقد ورد المبلغ للمشتري وإتاحة الوحدة'));
    }

    public function withdraw(Request $request, ReProject $project)
    {
        $this->ownProject($project);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'certified_percent' => 'required|numeric|min:0.01|max:100',
            'certificate_number' => 'required|string|max:60',
            'consultant_name' => 'nullable|string|max:150',
            'purpose' => 'nullable|string|max:255',
        ]);

        return $this->attempt(fn () => $this->svc->withdrawEscrow($project, (float) $data['amount'], $data['date'], (float) $data['certified_percent'], $data['certificate_number'], $data['consultant_name'] ?? null, $data['purpose'] ?? null),
            __('تم السحب من حساب الضمان'));
    }

    public function storeLoan(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'product_id' => ['nullable', Rule::exists('re_projects', 'product_id')->where('facility_id', $facility->id)],
            'lender' => 'required|string|max:150',
            'reference' => 'nullable|string|max:60',
            'principal' => 'required|numeric|min:1',
            'annual_rate' => 'required|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'term_months' => 'required|integer|min:1|max:600',
            'capitalise' => 'nullable|boolean',
        ]);
        $data['capitalise'] = (bool) ($data['capitalise'] ?? false);

        return $this->attempt(fn () => $this->svc->createLoan($facility->id, $data), __('تم تسجيل القرض'));
    }

    public function accrueInterest(Request $request)
    {
        $data = $request->validate(['period' => 'required|date_format:Y-m']);
        $r = null;
        try {
            $r = $this->svc->accrueInterest($this->facility()->id, $data['period']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('فوائد مرسملة') . ': ' . number_format($r['capitalised'], 2) . ' — ' . __('فوائد مصروفة') . ': ' . number_format($r['expensed'], 2));
    }

    public function repayLoan(Request $request, ReLoan $loan)
    {
        abort_unless((int) $loan->facility_id === (int) $this->facility()->id, 404);
        $data = $request->validate(['principal' => 'required|numeric|min:0', 'interest' => 'required|numeric|min:0', 'date' => 'required|date']);

        return $this->attempt(fn () => $this->svc->repayLoan($loan, (float) $data['principal'], (float) $data['interest'], $data['date']), __('تم سداد القسط'));
    }

    public function rett(Request $request)
    {
        $from = $request->input('from', now()->startOfYear()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $report = $this->svc->rettReport($this->facility()->id, $from, $to);

        return view('facility.accounting.real-estate.rett', compact('report', 'from', 'to'));
    }
}

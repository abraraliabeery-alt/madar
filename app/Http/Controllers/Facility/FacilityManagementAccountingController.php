<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Product;
use App\Services\CashFlowForecastService;
use App\Services\ConsolidationService;
use App\Services\CostCenterService;
use App\Services\RevenueRecognitionService;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Company-level management accounting: cost centres and branches with their profit and loss,
 * the expected cash flow, revenue by percentage of completion for all projects, and
 * consolidated statements across the owner's companies.
 */
class FacilityManagementAccountingController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        return [
            $data['from'] ?? today()->startOfYear()->toDateString(),
            $data['to'] ?? today()->toDateString(),
        ];
    }

    // ================================================================= cost centres & branches

    public function costCenters(Request $request, CostCenterService $svc)
    {
        $facility = $this->facility();
        if ($facility->isContractor()) {
            $svc->ensureProjectCenters($facility->id);
        }
        [$from, $to] = $this->range($request);
        $branchId = $request->integer('branch_id') ?: null;

        $branches = Branch::where('facility_id', $facility->id)->with('translations')->orderBy('code')->get();
        $centers = CostCenter::where('facility_id', $facility->id)->with(['translations', 'branch.translations', 'project.translations'])->orderBy('type')->orderBy('code')->get();
        $report = $svc->profitAndLoss($facility->id, $from, $to, $branchId);

        return view('facility.accounting.cost-centers', compact('branches', 'centers', 'report', 'from', 'to', 'branchId'));
    }

    public function storeBranch(Request $request, CostCenterService $svc)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
        ]));
        $branch = Branch::create(['facility_id' => $facility->id, 'code' => $svc->nextBranchCode($facility->id), 'is_active' => true]);
        \App\Support\Translations::syncFromRequest($branch, $request, ['name']);

        return back()->with('success', __('تمت إضافة الفرع'));
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        abort_unless($branch->facility_id === $this->facility()->id, 404);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]));
        $branch->update(['is_active' => $request->boolean('is_active')]);
        \App\Support\Translations::syncFromRequest($branch, $request, ['name']);

        return back()->with('success', __('تم حفظ الفرع'));
    }

    public function storeCenter(Request $request, CostCenterService $svc)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('facility_id', $facility->id)],
        ]));
        $center = CostCenter::create([
            'facility_id' => $facility->id,
            'branch_id' => $data['branch_id'] ?? null,
            'code' => $svc->nextCenterCode($facility->id),
            'type' => 'department',
            'is_active' => true,
        ]);
        \App\Support\Translations::syncFromRequest($center, $request, ['name']);

        return back()->with('success', __('تمت إضافة مركز التكلفة'));
    }

    public function updateCenter(Request $request, CostCenter $center)
    {
        $facility = $this->facility();
        abort_unless($center->facility_id === $facility->id, 404);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'nullable|string|max:255',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('facility_id', $facility->id)],
            'is_active' => 'nullable|boolean',
        ]));
        $center->update(['branch_id' => $data['branch_id'] ?? null, 'is_active' => $request->boolean('is_active')]);
        \App\Support\Translations::syncFromRequest($center, $request, ['name']);

        return back()->with('success', __('تم حفظ مركز التكلفة'));
    }

    // ================================================================= cash flow forecast

    public function cashForecast(Request $request, CashFlowForecastService $svc)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'months' => 'nullable|integer|min:3|max:24',
            'lag' => 'nullable|integer|min:0|max:6',
        ]);
        $months = (int) ($data['months'] ?? 6);
        $lag = (int) ($data['lag'] ?? 1);
        $forecast = $svc->forecast($facility->id, $months, $lag);

        return view('facility.accounting.cash-forecast', compact('forecast', 'months', 'lag'));
    }

    // ================================================================= revenue recognition

    public function revenueRecognition(RevenueRecognitionService $svc)
    {
        $facility = $this->facility();
        $projects = FacilityAccess::scopeProjects(Product::query())->where('facility_id', $facility->id)->projects()
            ->with('translations')->orderBy('id')->get();
        $rows = $projects->map(function ($p) use ($svc) {
            $calc = $svc->compute($p);

            return ['project' => $p, 'calc' => $calc, 'latest' => $svc->latest($p)];
        })->filter(fn ($r) => $r['calc']['contract_value'] > 0)->values();

        $totals = [
            'earned' => round($rows->sum(fn ($r) => $r['calc']['earned_to_date']), 2),
            'billed' => round($rows->sum(fn ($r) => $r['calc']['billed_to_date']), 2),
            'assets' => round($rows->sum(fn ($r) => max(0, $r['calc']['position'])), 2),
            'liabilities' => round($rows->sum(fn ($r) => max(0, -$r['calc']['position'])), 2),
            'provision' => round($rows->sum(fn ($r) => $r['calc']['loss_provision']), 2),
        ];

        return view('facility.accounting.revenue-recognition', compact('rows', 'totals'));
    }

    public function postAllRecognition(Request $request, RevenueRecognitionService $svc)
    {
        $facility = $this->facility();
        $data = $request->validate(['as_of_date' => 'required|date|before_or_equal:today', 'projects' => 'required|array', 'projects.*' => 'integer', 'method' => 'nullable|in:cost,survey']);
        $projects = FacilityAccess::scopeProjects(Product::query())->where('facility_id', $facility->id)->projects()
            ->whereIn('id', $data['projects'])->get();
        $done = 0;
        $errors = [];
        foreach ($projects as $p) {
            try {
                $svc->post($p, $data['as_of_date'], $data['method'] ?? null);
                $done++;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException | \DomainException $e) {
                $errors[] = ($p->title ?: '#' . $p->id) . ': ' . $e->getMessage();
            }
        }
        $back = back()->with('success', __('تم ترحيل الاعتراف بالإيراد') . ' (' . $done . ')');

        return $errors ? $back->withErrors($errors) : $back;
    }

    // ================================================================= consolidation

    public function consolidated(Request $request, ConsolidationService $svc)
    {
        $user = Auth::user();
        [$from, $to] = $this->range($request);
        $available = $svc->companies($user);
        $chosen = collect($request->input('companies', []))->map(fn ($v) => (int) $v)->filter();
        $companies = $chosen->isEmpty() ? $available : $available->whereIn('id', $chosen)->values();
        $report = $companies->isEmpty() ? null : $svc->report($companies, $from, $to);

        return view('facility.accounting.consolidated', compact('available', 'companies', 'report', 'from', 'to'));
    }

    /** Mark the intercompany accounts of the owner's companies (eliminated on consolidation). */
    public function intercompany(Request $request, ConsolidationService $svc)
    {
        $available = $svc->companies(Auth::user());
        $chosen = collect($request->input('companies', []))->map(fn ($v) => (int) $v)->filter();
        $companies = $chosen->isEmpty() ? $available : $available->whereIn('id', $chosen)->values();
        abort_if($companies->isEmpty(), 403);
        if ($request->boolean('setup')) {
            $companies->each(fn ($c) => ConsolidationService::ensureIntercompanyAccounts($c->id));
        } else {
            $codes = collect(preg_split('/[\s,،]+/u', (string) $request->input('codes')))->filter()->map(fn ($c) => trim($c))->values()->all();
            $svc->flagIntercompany($companies, $codes);
        }

        return redirect()->route('facility.accounting.reports.consolidated', ['companies' => $companies->pluck('id')->all()])->with('success', __('تم حفظ الحسابات البينية'));
    }
}

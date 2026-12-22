<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ContractClaim;
use App\Models\DelayTerm;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\RetentionReleasePlan;
use App\Models\Subcontract;
use App\Models\SubcontractGuarantee;
use App\Services\ContractClaimsService;
use App\Services\ContractingService;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Contract administration on the commercial page (tab "claims"): claims and extensions of time,
 * delay penalties, the retention release schedule; schedule logic (critical path); and the
 * company register of subcontractors with the guarantees we hold from them.
 */
class FacilityContractsController extends Controller
{
    public function __construct(private ContractClaimsService $svc)
    {
    }

    private function project(Product $project): Product
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($project->facility_id === $facility->id && $project->isProject(), 404);

        return $project;
    }

    private function owned($model, Product $project)
    {
        abort_unless((int) $model->product_id === (int) $project->id, 404);

        return $model;
    }

    private function back(Product $project, string $tab, string $msg)
    {
        return redirect()->route('facility.projects.commercial', [$project, 'tab' => $tab])->with('success', $msg);
    }

    private function subRule(Product $project): array
    {
        return ['nullable', 'required_if:party,subcontractor', 'integer', Rule::exists('subcontracts', 'id')->where('product_id', $project->id)];
    }

    /** Data of the "claims" tab. */
    public static function tabData(Product $project): array
    {
        $svc = app(ContractClaimsService::class);
        $contracting = app(ContractingService::class);
        $subs = Subcontract::where('product_id', $project->id)->with('translations')->get();
        $terms = DelayTerm::where('product_id', $project->id)->with('subcontract.translations')->get()
            ->map(fn ($t) => ['term' => $t, 'calc' => $svc->penalty($t), 'runs' => $t->penalties()->latest('id')->get()]);
        $parties = collect([['party' => 'client', 'sub' => null]])->concat($subs->map(fn ($s) => ['party' => 'subcontractor', 'sub' => $s]));
        $retention = $parties->map(fn ($p) => $p + [
            'total' => $svc->retentionTotal($project->id, $p['party'], $p['sub']?->id),
            'held' => $contracting->retentionHeld($project->id, $p['party'], $p['sub']?->id),
            'plans' => RetentionReleasePlan::where('product_id', $project->id)->where('party', $p['party'])->where('subcontract_id', $p['sub']?->id)
                ->with('certificate')->orderBy('due_date')->orderBy('id')->get(),
        ])->filter(fn ($r) => $r['total'] > 0 || $r['plans']->isNotEmpty() || $r['party'] === 'client')->values();

        return [
            'claims' => ContractClaim::where('product_id', $project->id)->with(['translations', 'subcontract.translations', 'variationOrder'])->orderByDesc('id')->get(),
            'claimSubs' => $subs,
            'delayTerms' => $terms,
            'eotClient' => $svc->extensionDays($project),
            'retentionPlans' => $retention,
        ];
    }

    // ================================================================= claims

    public function storeClaim(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(\App\Support\Translations::rules(['title', 'description', 'basis']) + [
            'party' => 'required|in:client,subcontractor',
            'subcontract_id' => $this->subRule($project),
            'type' => 'required|in:time,cost,both',
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'basis' => 'nullable|string|max:500',
            'event_date' => 'nullable|date',
            'submitted_date' => 'nullable|date|before_or_equal:today',
            'claimed_days' => 'nullable|required_if:type,time,both|integer|min:0|max:3650',
            'claimed_amount' => 'nullable|required_if:type,cost,both|numeric|min:0',
        ]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $claim = $this->svc->create($project, $data);
        \App\Support\Translations::sync($claim, $request->input('translations'), ['title', 'description', 'basis']);

        return $this->back($project, 'claims', __('تم تسجيل المطالبة') . ' ' . $claim->ref);
    }

    public function decideClaim(Request $request, Product $project, ContractClaim $claim)
    {
        $this->owned($claim, $project);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected,withdrawn,submitted',
            'approved_days' => 'nullable|integer|min:0|max:3650',
            'approved_amount' => 'nullable|numeric|min:0',
            'decision_notes' => 'nullable|string|max:5000',
        ]);
        if ($data['decision'] === 'submitted') {
            abort_unless($claim->status === 'draft', 422);
            $claim->update(['status' => 'submitted', 'submitted_date' => today()]);

            return $this->back($project, 'claims', __('تم تقديم المطالبة'));
        }
        $this->svc->decide($claim, $data['decision'], (int) ($data['approved_days'] ?? 0), (float) ($data['approved_amount'] ?? 0), $data['decision_notes'] ?? null);
        $claim->refresh();
        $msg = match ($claim->status) {
            'approved', 'partial' => __('تم اعتماد المطالبة') . ($claim->variation_order_id ? ' — ' . __('وأضيفت كأمر تغيير معتمد يفوتر في المستخلصات') : ''),
            default => __('تم حفظ القرار'),
        };

        return $this->back($project, 'claims', $msg);
    }

    // ================================================================= delay penalties

    public function storeTerms(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'party' => 'required|in:client,subcontractor',
            'subcontract_id' => $this->subRule($project),
            'completion_date' => 'required|date',
            'actual_completion_date' => 'nullable|date',
            'rate_type' => 'required|in:percent,amount',
            'rate' => 'required|numeric|min:0.0001|max:1000000',
            'cap_percent' => 'required|numeric|min:0|max:100',
            'base_amount' => 'nullable|numeric|min:0',
        ]);
        $this->svc->saveTerms($project, $data);

        return $this->back($project, 'claims', __('تم حفظ شروط غرامة التأخير'));
    }

    public function applyPenalty(Request $request, Product $project, DelayTerm $term)
    {
        $this->owned($term, $project);
        $data = $request->validate(['as_of_date' => 'required|date|before_or_equal:today']);
        $run = $this->svc->applyPenalty($term, $data['as_of_date']);

        return $this->back($project, 'claims', __('تم ترحيل غرامة التأخير') . ' (' . number_format((float) $run->amount, 2) . ')');
    }

    // ================================================================= retention release schedule

    public function storePlan(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'party' => 'required|in:client,subcontractor',
            'subcontract_id' => $this->subRule($project),
            'milestone' => 'required|in:provisional_handover,final_handover,custom',
            'percent' => 'required|numeric|min:1|max:100',
            'due_date' => 'nullable|date',
        ]);
        $this->svc->addPlan($project, $data);

        return $this->back($project, 'claims', __('تمت إضافة مرحلة الإفراج'));
    }

    public function releasePlan(Product $project, RetentionReleasePlan $plan)
    {
        $this->owned($plan, $project);
        $cert = $this->svc->releasePlan($plan);

        return $this->back($project, $plan->party === 'client' ? 'certificates' : 'subcontracts', __('تم تجهيز مستخلص الإفراج') . ' (' . number_format((float) $cert->net_amount, 2) . ') — ' . __('اعتمده لإصدار فاتورته'));
    }

    public function destroyPlan(Product $project, RetentionReleasePlan $plan)
    {
        $this->owned($plan, $project);
        abort_unless($plan->status === 'planned', 422, __('المرحلة مفرج عنها'));
        $plan->delete();

        return $this->back($project, 'claims', __('تم حذف مرحلة الإفراج'));
    }

    // ================================================================= schedule logic

    public function saveLinks(Request $request, Product $project, ProjectPhase $phase)
    {
        $this->owned($phase, $project);
        $data = $request->validate([
            'preds' => 'nullable|array',
            'preds.*.predecessor_id' => ['nullable', 'integer', Rule::exists('project_phases', 'id')->where('product_id', $project->id)],
            'preds.*.type' => 'nullable|in:FS,SS',
            'preds.*.lag_days' => 'nullable|integer|min:-365|max:365',
            'boq' => 'nullable|array',
            'boq.*' => ['integer', Rule::exists('boq_items', 'id')->where('product_id', $project->id)],
        ]);
        $this->svc->saveLinks($phase, $data['preds'] ?? [], $data['boq'] ?? []);

        return $this->back($project, 'schedule', __('تم حفظ ربط المرحلة'));
    }

    public function syncProgress(Product $project)
    {
        $this->project($project);
        $n = $this->svc->syncProgressFromBoq($project);

        return $this->back($project, 'schedule', __('تم تحديث نسب الإنجاز من المستخلصات') . ' (' . $n . ')');
    }

    // ================================================================= subcontractors register

    public function subcontractors()
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $contracting = app(ContractingService::class);
        $ids = FacilityAccess::visibleProjectIds(Auth::user());
        $subs = Subcontract::where('facility_id', $facility->id)->when($ids !== null, fn ($q) => $q->whereIn('product_id', $ids))
            ->with(['translations', 'certificates'])->orderByDesc('id')->get();
        $projects = Product::whereIn('id', $subs->pluck('product_id'))->with('translations')->get()->keyBy('id');
        $guarantees = SubcontractGuarantee::whereIn('subcontract_id', $subs->pluck('id'))->with('translations')->orderBy('expiry_date')->get()->groupBy('subcontract_id');
        $claims = ContractClaim::where('party', 'subcontractor')->whereIn('subcontract_id', $subs->pluck('id'))->get()->groupBy('subcontract_id');
        $ncrs = \App\Models\Ncr::whereIn('subcontract_id', $subs->pluck('id'))->where('status', '!=', 'closed')->get()->groupBy('subcontract_id');
        $rows = $subs->map(function ($s) use ($contracting, $guarantees, $claims, $ncrs) {
            $approved = $s->certificates->where('status', 'approved');

            return [
                'sub' => $s,
                'certified' => round((float) $approved->where('kind', 'progress')->sum('gross_this'), 2),
                'certificates' => $s->certificates->count(),
                'retention' => $contracting->retentionHeld($s->product_id, 'subcontractor', $s->id),
                'guarantees' => $guarantees[$s->id] ?? collect(),
                'claims_open' => ($claims[$s->id] ?? collect())->whereIn('status', ['draft', 'submitted'])->count(),
                'ncrs_open' => ($ncrs[$s->id] ?? collect())->count(),
            ];
        });

        return view('facility.subcontractors.index', compact('rows', 'projects'));
    }

    private function mineSub(Subcontract $sub): Subcontract
    {
        abort_unless($sub->facility_id === Auth::user()->facilities()->firstOrFail()->id, 404);
        abort_unless(FacilityAccess::canSeeProject(Auth::user(), $sub->product_id), 403);

        return $sub;
    }

    public function storeGuarantee(Request $request, Subcontract $subcontract)
    {
        $this->mineSub($subcontract);
        $data = $request->validate(\App\Support\Translations::rules(['notes'], false) + [
            'type' => ['required', Rule::in(SubcontractGuarantee::TYPES)],
            'bank_name' => 'nullable|string|max:150',
            'guarantee_number' => 'nullable|string|max:80',
            'amount' => 'required|numeric|min:0.01',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:issue_date',
            'notes' => 'nullable|string|max:500',
        ]);
        $g = SubcontractGuarantee::create(collect($data)->except(['notes', 'translations'])->all() + ['facility_id' => $subcontract->facility_id, 'subcontract_id' => $subcontract->id, 'status' => 'held', 'created_by' => Auth::id()]);
        if ($request->has('translations')) {
            if (array_filter(array_column((array) $request->input('translations'), 'notes'))) {
                \App\Support\Translations::sync($g, $request->input('translations'), ['notes']);
            }
        } elseif (filled($data['notes'] ?? null)) {
            $g->translations()->create(['locale' => app()->getLocale(), 'notes' => $data['notes']]);
        }

        return back()->with('success', __('تم تسجيل الضمان'));
    }

    public function updateGuarantee(Request $request, SubcontractGuarantee $guarantee)
    {
        $this->mineSub($guarantee->subcontract);
        $data = $request->validate([
            'action' => 'required|in:return,claim,extend',
            'expiry_date' => 'nullable|required_if:action,extend|date',
        ]);
        if ($data['action'] === 'claim') {
            $this->svc->claimGuarantee($guarantee);
        } else {
            abort_unless($guarantee->status === 'held', 422, __('الضمان غير محتفظ به'));
            $guarantee->update($data['action'] === 'return' ? ['status' => 'returned', 'returned_at' => now()] : ['expiry_date' => $data['expiry_date']]);
        }

        return back()->with('success', __('تم تحديث الضمان'));
    }
}

<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\BoqItem;
use App\Models\DailyReport;
use App\Models\DailyReportLabour;
use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\Ncr;
use App\Models\PettyCashFund;
use App\Models\PettyCashTransaction;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\SafetyIncident;
use App\Models\Subcontract;
use App\Services\SiteOperationsService;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Site page of a project (الموقع): daily reports, equipment hours, the project's petty cash,
 * and quality & safety (incidents, checklists, non-conformance reports).
 */
class FacilitySiteController extends Controller
{
    public const TABS = [
        'daily' => ['fa-clipboard-list', 'التقرير اليومي', 'site.daily.view'],
        'equipment' => ['fa-truck-monster', 'المعدات', 'equipment.view'],
        'petty' => ['fa-wallet', 'العهدة النقدية', 'pettycash.view'],
        'hse' => ['fa-helmet-safety', 'الجودة والسلامة', 'hse.view'],
    ];

    public function __construct(private SiteOperationsService $svc)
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

    private function back(Product $project, string $tab, string $msg, array $extra = [])
    {
        return redirect()->route('facility.projects.site', [$project, 'tab' => $tab] + $extra)->with('success', $msg);
    }

    private function boqRule(Product $project): array
    {
        return ['nullable', 'integer', Rule::exists('boq_items', 'id')->where('product_id', $project->id)];
    }

    // ================================================================= page

    public function show(Request $request, Product $project)
    {
        $this->project($project);
        $project->load('translations');
        $user = $request->user();
        $tabs = array_filter(self::TABS, fn ($t) => FacilityAccess::can($user, $t[2]));
        abort_if(!$tabs, 403);
        $tab = $request->input('tab');
        $tab = isset($tabs[$tab]) ? $tab : array_key_first($tabs);

        // Lines of variation orders that are not approved yet are not on site
        $boq = BoqItem::where('product_id', $project->id)->with(['translations', 'variationOrder'])->orderBy('sort')->orderBy('id')->get()
            ->filter(fn ($i) => !$i->variation_order_id || $i->variationOrder?->status === 'approved')->values();
        $data = compact('project', 'tabs', 'tab', 'boq');

        if ($tab === 'daily') {
            $data['reports'] = DailyReport::where('product_id', $project->id)->withCount('labour')->withSum('labour', 'workers')
                ->withSum('labour', 'cost')->orderByDesc('report_date')->limit(60)->get();
            $report = $request->integer('report') ? DailyReport::where('product_id', $project->id)->with(['translations', 'labour.subcontract.translations', 'progress', 'equipmentLogs.equipment.translations'])->find($request->integer('report')) : null;
            $data['report'] = $report;
            $data['staff'] = $report ? $this->svc->staffOnSite($report) : 0;
            $data['subcontracts'] = Subcontract::where('product_id', $project->id)->with('translations')->get();
            $data['equipmentList'] = Equipment::where('facility_id', $project->facility_id)->where('status', '!=', 'out_of_service')->with('translations')->orderBy('code')->get();
            $data['reported'] = $this->svc->reportedProgress($project);
            $data['photos'] = $report ? \App\Models\WorkspaceDocument::where('product_id', $project->id)->where('attachable_type', 'daily_report')->where('attachable_id', $report->id)->with('revisions')->get() : collect();
        } elseif ($tab === 'equipment') {
            $data['logs'] = EquipmentLog::where('product_id', $project->id)->with(['equipment.translations', 'boqItem', 'dailyReport'])->orderByDesc('log_date')->orderByDesc('id')->limit(100)->get();
            $data['equipmentList'] = Equipment::where('facility_id', $project->facility_id)->where('status', '!=', 'out_of_service')->with('translations')->orderBy('code')->get();
            $data['byEquipment'] = EquipmentLog::where('product_id', $project->id)->selectRaw('equipment_id, SUM(hours) h, SUM(cost) c')->groupBy('equipment_id')->get()->keyBy('equipment_id');
        } elseif ($tab === 'petty') {
            $funds = PettyCashFund::where('facility_id', $project->facility_id)->where(fn ($q) => $q->where('product_id', $project->id)->orWhere('custodian_user_id', $user->id))
                ->with(['translations', 'custodian'])->get();
            $data['funds'] = $funds->map(fn ($f) => ['fund' => $f, 'balance' => $this->svc->fundBalance($f)]);
            $data['transactions'] = PettyCashTransaction::where('product_id', $project->id)->orWhereIn('petty_cash_fund_id', $funds->pluck('id'))
                ->with(['translations', 'fund.translations'])->orderByDesc('transaction_date')->orderByDesc('id')->limit(100)->get()
                ->filter(fn ($t) => $t->facility_id === $project->facility_id);
        } elseif ($tab === 'hse') {
            $data['kpis'] = $this->svc->safetyKpis($project->facility_id, $project->id);
            $data['incidents'] = SafetyIncident::where('product_id', $project->id)->with('translations')->orderByDesc('occurred_at')->get();
            $data['templates'] = InspectionTemplate::where('facility_id', $project->facility_id)->where('is_active', true)->with(['translations', 'items.translations'])->get();
            $data['inspections'] = Inspection::where('product_id', $project->id)->with(['template.translations', 'inspector', 'boqItem'])->orderByDesc('inspection_date')->orderByDesc('id')->limit(50)->get();
            $data['ncrs'] = Ncr::where('product_id', $project->id)->with(['translations', 'subcontract.translations', 'boqItem'])->orderByRaw("status = 'closed'")->orderByDesc('id')->get();
            $data['subcontracts'] = Subcontract::where('product_id', $project->id)->with('translations')->get();
        }

        return view('facility.projects.site', $data);
    }

    // ================================================================= daily reports

    public function storeReport(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(['report_date' => 'required|date|before_or_equal:today', 'copy_previous' => 'nullable|boolean']);
        $existing = DailyReport::where('product_id', $project->id)->where('submitted_by_facility_id', 0)->whereDate('report_date', $data['report_date'])->first();
        if ($existing) {
            return $this->back($project, 'daily', __('تقرير هذا اليوم موجود — فتحناه لك'), ['report' => $existing->id]);
        }
        $copied = false;
        $report = DB::transaction(function () use ($project, $data, $request, &$copied) {
            $report = DailyReport::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'report_date' => $data['report_date'],
                'status' => 'draft',
                'created_by' => Auth::id(),
            ]);
            // Most days look like the day before: same crews, same items — the engineer only corrects what changed
            if ($request->boolean('copy_previous')) {
                $copied = $this->svc->copyFromPrevious($report);
            }

            return $report;
        });

        return $this->back($project, 'daily', $copied ? __('تم إنشاء التقرير منسوخا من آخر تقرير — عدل ما تغير واحفظ') : __('تم إنشاء التقرير اليومي'), ['report' => $report->id]);
    }

    /** Site photos from the phone camera, kept with the project's documents and linked to the report. */
    public function storePhotos(Request $request, Product $project, DailyReport $report, \App\Services\ProjectWorkspaceService $ws)
    {
        $this->owned($report, $project);
        abort_if($report->status === 'approved', 422, __('التقرير معتمد ولا يتعدل'));
        $request->validate(['photos' => 'required|array|max:12', 'photos.*' => 'image|max:12288'], [], ['photos.*' => __('الصورة')]);
        foreach ($request->file('photos') as $i => $photo) {
            $ws->upload($project, (int) $project->facility_id, $photo, __('صورة موقع') . ' ' . $report->report_date->format('Y-m-d') . ' #' . ($i + 1), null, 'site', 'all', 'daily_report', $report->id);
        }

        return $this->back($project, 'daily', __('تم رفع الصور') . ' (' . count($request->file('photos')) . ')', ['report' => $report->id]);
    }

    public function photo(Product $project, \App\Models\WorkspaceDocumentRevision $revision)
    {
        $this->project($project);
        $doc = $revision->document;
        abort_unless($doc && (int) $doc->product_id === (int) $project->id && $doc->attachable_type === 'daily_report', 404);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($revision->path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($revision->path, $revision->original_name);
    }

    public function updateReport(Request $request, Product $project, DailyReport $report)
    {
        $this->owned($report, $project);
        abort_if($report->status === 'approved', 422, __('التقرير معتمد ولا يتعدل'));
        $data = $request->validate(\App\Support\Translations::rules(['work_done', 'obstacles', 'notes'], false) + [
            'weather' => ['nullable', Rule::in(DailyReport::WEATHER)],
            'temperature' => 'nullable|numeric|between:-20,70',
            'work_hours' => 'nullable|numeric|between:0,24',
            'work_stopped' => 'nullable|boolean',
            'work_done' => 'nullable|string|max:5000',
            'obstacles' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:5000',
            'labour' => 'nullable|array',
            'labour.*.trade' => ['nullable', Rule::in(DailyReportLabour::TRADES)],
            'labour.*.subcontract_id' => ['nullable', 'integer', Rule::exists('subcontracts', 'id')->where('product_id', $project->id)],
            'labour.*.boq_item_id' => $this->boqRule($project),
            'labour.*.workers' => 'nullable|integer|min:0|max:5000',
            'labour.*.hours' => 'nullable|numeric|min:0|max:24',
            'labour.*.daily_rate' => 'nullable|numeric|min:0|max:100000',
            'progress' => 'nullable|array',
            'progress.*.boq_item_id' => $this->boqRule($project),
            'progress.*.quantity' => 'nullable|numeric|min:0',
        ]);
        DB::transaction(function () use ($report, $data, $request) {
            $report->update([
                'weather' => $data['weather'] ?? null,
                'temperature' => $data['temperature'] ?? null,
                'work_hours' => $data['work_hours'] ?? null,
                'work_stopped' => $request->boolean('work_stopped'),
            ]);
            if ($request->has('translations')) {
                \App\Support\Translations::sync($report, $request->input('translations'), ['work_done', 'obstacles', 'notes']);
            } else {
                $report->translations()->updateOrCreate(['locale' => app()->getLocale()], [
                    'work_done' => $data['work_done'] ?? null,
                    'obstacles' => $data['obstacles'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);
            }
            $report->labour()->delete();
            foreach ($data['labour'] ?? [] as $l) {
                if (empty($l['workers'])) {
                    continue;
                }
                $sub = $l['subcontract_id'] ?? null;
                $rate = $sub ? 0 : (float) ($l['daily_rate'] ?? 0);
                $report->labour()->create([
                    'trade' => $l['trade'] ?? 'labourer',
                    'subcontract_id' => $sub,
                    'boq_item_id' => $l['boq_item_id'] ?? null,
                    'workers' => (int) $l['workers'],
                    'hours' => $l['hours'] ?? 8,
                    'daily_rate' => $rate,
                    'cost' => round((int) $l['workers'] * $rate, 2),
                ]);
            }
            $report->progress()->delete();
            foreach ($data['progress'] ?? [] as $p) {
                if (!empty($p['boq_item_id']) && (float) ($p['quantity'] ?? 0) > 0) {
                    $report->progress()->create(['boq_item_id' => $p['boq_item_id'], 'quantity' => $p['quantity']]);
                }
            }
        });

        return $this->back($project, 'daily', __('تم حفظ التقرير اليومي'), ['report' => $report->id]);
    }

    public function submitReport(Product $project, DailyReport $report)
    {
        $this->owned($report, $project);
        $this->svc->submitReport($report);

        return $this->back($project, 'daily', __('تم رفع التقرير للاعتماد'), ['report' => $report->id]);
    }

    public function approveReport(Product $project, DailyReport $report)
    {
        $this->owned($report, $project);
        $this->svc->approveReport($report);

        return $this->back($project, 'daily', __('تم اعتماد التقرير ونزلت تكلفة العمالة والمعدات على المشروع'), ['report' => $report->id]);
    }

    public function destroyReport(Product $project, DailyReport $report)
    {
        $this->owned($report, $project);
        abort_if($report->status === 'approved', 422, __('التقرير معتمد ولا ينحذف'));
        DB::transaction(function () use ($report) {
            foreach ($report->equipmentLogs as $log) {
                $this->svc->removeLog($log);
            }
            $report->delete();
        });

        return $this->back($project, 'daily', __('تم حذف التقرير'));
    }

    // ================================================================= equipment hours

    public function storeEquipmentLog(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'equipment_id' => ['required', 'integer', Rule::exists('equipment', 'id')->where('facility_id', $project->facility_id)],
            'daily_report_id' => ['nullable', 'integer', Rule::exists('daily_reports', 'id')->where('product_id', $project->id)],
            'boq_item_id' => $this->boqRule($project),
            'log_date' => 'nullable|date|before_or_equal:today',
            'hours' => 'required|numeric|min:0.25|max:24',
            'idle_hours' => 'nullable|numeric|min:0|max:24',
            'fuel_litres' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
        ]);
        $report = !empty($data['daily_report_id']) ? DailyReport::find($data['daily_report_id']) : null;
        abort_if($report && $report->status === 'approved', 422, __('التقرير معتمد ولا يتعدل'));
        $this->svc->logEquipment(Equipment::findOrFail($data['equipment_id']), $data + ['product_id' => $project->id], $report);

        return $report
            ? $this->back($project, 'daily', __('تمت إضافة ساعات المعدة للتقرير'), ['report' => $report->id])
            : $this->back($project, 'equipment', __('تم تسجيل ساعات التشغيل وتحميل تكلفتها على المشروع'));
    }

    public function destroyEquipmentLog(Product $project, EquipmentLog $log)
    {
        $this->owned($log, $project);
        $reportId = $log->daily_report_id;
        $this->svc->removeLog($log);

        return $reportId
            ? $this->back($project, 'daily', __('تم حذف سجل المعدة'), ['report' => $reportId])
            : $this->back($project, 'equipment', __('تم حذف سجل المعدة وعكس تكلفته'));
    }

    // ================================================================= petty cash

    public function storeExpense(Request $request, Product $project, PettyCashFund $fund)
    {
        $this->project($project);
        abort_unless($fund->facility_id === $project->facility_id && $fund->status === 'active', 404);
        $data = $request->validate(\App\Support\Translations::rules(['description']) + [
            'transaction_date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|min:0.01',
            'vat_amount' => 'nullable|numeric|min:0',
            'cost_type' => ['required', Rule::in(ProjectCostEntry::TYPES)],
            'boq_item_id' => $this->boqRule($project),
            'receipt_number' => 'nullable|string|max:60',
            'supplier_name' => 'nullable|string|max:150',
            'description' => 'required_without:translations|nullable|string|max:500',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $tx = $this->svc->addExpense($fund, $data + ['product_id' => $project->id]);
        \App\Support\Translations::sync($tx, $request->input('translations'), ['description']);

        return $this->back($project, 'petty', __('تم تسجيل المصروف وينتظر الاعتماد'));
    }

    private function projectTx(Product $project, PettyCashTransaction $tx): PettyCashTransaction
    {
        abort_unless($tx->facility_id === $project->facility_id && (int) $tx->product_id === (int) $project->id, 404);

        return $tx;
    }

    public function approveExpense(Product $project, PettyCashTransaction $tx)
    {
        $this->svc->approveExpense($this->projectTx($project, $tx));

        return $this->back($project, 'petty', __('تم اعتماد المصروف وتحميله على المشروع'));
    }

    public function rejectExpense(Product $project, PettyCashTransaction $tx)
    {
        $this->svc->rejectExpense($this->projectTx($project, $tx));

        return $this->back($project, 'petty', __('تم رفض المصروف'));
    }

    // ================================================================= quality & safety

    public function storeIncident(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'occurred_at' => 'required|date|before_or_equal:now',
            'type' => ['required', Rule::in(SafetyIncident::TYPES)],
            'severity' => ['required', Rule::in(SafetyIncident::SEVERITIES)],
            'injured_count' => 'nullable|integer|min:0|max:500',
            'lost_days' => 'nullable|integer|min:0|max:3650',
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
        ] + \App\Support\Translations::rules(['title', 'description']));
        $incident = SafetyIncident::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'number' => SiteOperationsService::nextNumber(SafetyIncident::class, $project->facility_id),
            'occurred_at' => $data['occurred_at'],
            'type' => $data['type'],
            'severity' => $data['severity'],
            'injured_count' => $data['injured_count'] ?? 0,
            'lost_days' => $data['lost_days'] ?? 0,
            'status' => 'open',
            'reported_by' => Auth::id(),
        ]);
        \App\Support\Translations::syncFromRequest($incident, $request, ['title', 'description'], 'title');

        return $this->back($project, 'hse', __('تم تسجيل الحادث') . ' ' . $incident->ref);
    }

    public function closeIncident(Request $request, Product $project, SafetyIncident $incident)
    {
        $this->owned($incident, $project);
        $data = $request->validate(\App\Support\Translations::rules(['root_cause', 'corrective_action']) + [
            'root_cause' => 'required_without:translations|nullable|string|max:5000',
            'corrective_action' => 'required_without:translations|nullable|string|max:5000',
            'lost_days' => 'nullable|integer|min:0|max:3650',
        ]);
        $incident->update(['status' => 'closed', 'closed_at' => now(), 'lost_days' => $data['lost_days'] ?? $incident->lost_days]);
        if ($request->has('translations')) {
            \App\Support\Translations::merge($incident, $request->input('translations'), ['root_cause', 'corrective_action'], ['title' => $incident->tr('title')]);
        } else {
            $incident->translations()->updateOrCreate(['locale' => app()->getLocale()], [
                'title' => $incident->tr('title'),
                'root_cause' => $data['root_cause'],
                'corrective_action' => $data['corrective_action'],
            ]);
        }

        return $this->back($project, 'hse', __('تم إغلاق الحادث'));
    }

    public function storeInspection(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(\App\Support\Translations::rules(['notes'], false) + [
            'inspection_template_id' => ['required', 'integer', Rule::exists('inspection_templates', 'id')->where('facility_id', $project->facility_id)],
            'boq_item_id' => $this->boqRule($project),
            'subcontract_id' => ['nullable', 'integer', Rule::exists('subcontracts', 'id')->where('product_id', $project->id)],
            'inspection_date' => 'required|date|before_or_equal:today',
            'answers' => 'required|array',
            'answers.*' => 'in:pass,fail,na',
            'notes' => 'nullable|string|max:5000',
            'raise_ncr' => 'nullable|boolean',
        ]);
        $template = InspectionTemplate::with('items.translations', 'translations')->findOrFail($data['inspection_template_id']);
        $inspection = $this->svc->recordInspection($project, $template, $data + ['raise_ncr' => $request->boolean('raise_ncr')]);
        if ($request->has('translations') && array_filter(array_column((array) $request->input('translations'), 'notes'))) {
            $inspection->translations()->delete();
            \App\Support\Translations::sync($inspection, $request->input('translations'), ['notes']);
        }

        return $this->back($project, 'hse', $inspection->result === 'pass' ? __('تم حفظ الفحص: مطابق') : __('تم حفظ الفحص: غير مطابق'));
    }

    public function storeNcr(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['title', 'description']), [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'boq_item_id' => $this->boqRule($project),
            'subcontract_id' => ['nullable', 'integer', Rule::exists('subcontracts', 'id')->where('product_id', $project->id)],
            'severity' => 'required|in:minor,major',
            'due_date' => 'nullable|date',
        ]));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $ncr = $this->svc->raiseNcr($project, $data);
        if ($request->has('translations')) {
            \App\Support\Translations::sync($ncr, $request->input('translations'), ['title', 'description']);
        }

        return $this->back($project, 'hse', __('تم فتح تقرير عدم مطابقة') . ' ' . $ncr->ref);
    }

    public function updateNcr(Request $request, Product $project, Ncr $ncr)
    {
        $this->owned($ncr, $project);
        $data = $request->validate(\App\Support\Translations::rules(['root_cause', 'corrective_action'], false) + [
            'status' => 'required|in:open,action_taken,closed',
            'root_cause' => 'nullable|string|max:5000',
            'corrective_action' => 'nullable|string|max:5000',
        ]);
        $data['corrective_action'] ??= collect($data['translations'] ?? [])->pluck('corrective_action')->filter()->first();
        abort_if($data['status'] === 'closed' && blank($data['corrective_action'] ?? $ncr->tr('corrective_action')), 422, __('اكتب الإجراء التصحيحي قبل الإغلاق'));
        $ncr->update([
            'status' => $data['status'],
            'closed_at' => $data['status'] === 'closed' ? now() : null,
            'closed_by' => $data['status'] === 'closed' ? Auth::id() : null,
        ]);
        $fields = array_filter(['root_cause' => $data['root_cause'] ?? null, 'corrective_action' => $data['corrective_action'] ?? null], 'filled');
        if ($request->has('translations')) {
            \App\Support\Translations::merge($ncr, $request->input('translations'), ['root_cause', 'corrective_action'], ['title' => $ncr->tr('title')]);
        } elseif ($fields) {
            $ncr->translations()->updateOrCreate(['locale' => app()->getLocale()], $fields + ['title' => $ncr->tr('title')]);
        }

        return $this->back($project, 'hse', __('تم تحديث تقرير عدم المطابقة'));
    }
}

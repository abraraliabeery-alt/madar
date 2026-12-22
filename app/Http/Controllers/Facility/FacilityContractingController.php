<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\BoqItem;
use App\Models\Contract;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\Subcontract;
use App\Models\VariationOrder;
use App\Services\ContractingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Project commercial workspace: BOQ, interim payment certificates with
 * retention, variation orders, subcontractors and the schedule.
 */
class FacilityContractingController extends Controller
{
    public function __construct(private ContractingService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function project(Product $project): Product
    {
        abort_unless($project->facility_id === $this->facility()->id && $project->isProject(), 404);

        return $project;
    }

    private function localeRule(): string
    {
        return 'in:' . implode(',', array_keys(config('locales.available')));
    }

    private function back(Product $project, string $tab, string $msg)
    {
        return redirect()->route('facility.projects.commercial', [$project, 'tab' => $tab])->with('success', $msg);
    }

    // ------------------------------------------------------------------ page

    public function show(Request $request, Product $project)
    {
        $this->project($project);
        $project->load('translations');
        $tab = $request->input('tab', 'boq');
        // Roles that only update progress land on the schedule
        if (!\App\Support\FacilityAccess::can($request->user(), 'contracting.commercial.view')) {
            $tab = 'schedule';
        }

        $boq = BoqItem::where('product_id', $project->id)->with(['translations', 'variationOrder.translations'])->orderBy('sort')->orderBy('id')->get();
        $certifiedQty = $boq->mapWithKeys(fn ($i) => [$i->id => $this->svc->certifiedQty($i)]);
        $summary = $this->svc->boqSummary($project);

        $certificates = PaymentCertificate::where('product_id', $project->id)->with(['subcontract.translations', 'invoice'])->orderByDesc('id')->get();
        $variations = VariationOrder::where('product_id', $project->id)->with(['translations', 'items.translations'])->orderByDesc('number')->get();
        $subcontracts = Subcontract::where('product_id', $project->id)->with(['translations', 'certificates'])->latest()->get();
        $phases = ProjectPhase::where('product_id', $project->id)->with('translations')->orderBy('sort')->orderBy('start_date')->get();
        $schedule = $this->svc->scheduleSummary($project);
        $contracts = Contract::where('product_id', $project->id)->where('facility_id', $project->facility_id)->whereNotIn('status', ['cancelled', 'terminated'])->get();

        $retention = [
            'client' => $this->svc->retentionHeld($project->id, 'client'),
            'subs' => $subcontracts->mapWithKeys(function ($s) {
                $approved = $s->certificates->where('party', 'subcontractor')->where('status', 'approved');
                $held = $approved->where('kind', 'progress')->sum('retention_amount');
                $released = $approved->where('kind', 'retention_release')->sum('net_amount');

                return [$s->id => round(max(0, $held - $released), 2)];
            }),
        ];

        $sourceQuote = $boq->isEmpty() ? $this->svc->sourceQuote($project) : null;
        $importPreview = $request->filled('import') ? app(\App\Services\BoqImportService::class)->recall((int) $request->user()->id, $project, (string) $request->input('import')) : null;
        $importToken = $importPreview ? (string) $request->input('import') : null;
        // executed quantities from approved daily site reports: the basis of the next certificate
        $dailyQty = $tab === 'certificates' ? $this->svc->dailyExecutedQty($project, $request->input('daily_to')) : [];

        // Advance payment per execution contract, and the project's bank guarantees
        $advances = $contracts->where('contract_type', 'execution')->mapWithKeys(fn ($c) => [$c->id => $this->svc->advanceStatus($c)]);
        $guarantees = \App\Models\BankGuarantee::where('facility_id', $project->facility_id)
            ->where(fn ($q) => $q->where('product_id', $project->id)->orWhereIn('contract_id', $contracts->pluck('id')))
            ->with('translations')->orderByRaw("status = 'active' desc")->orderBy('expiry_date')->get();

        // Budget vs actual cost per BOQ line, direct costs, and revenue by percentage of completion
        $costs = null;
        $recognition = null;
        $purchaseLines = collect();
        $costEntries = collect();
        if ($tab === 'costs') {
            $costs = app(\App\Services\ProjectCostService::class)->report($project);
            $rr = app(\App\Services\RevenueRecognitionService::class);
            $recognition = [
                'preview' => $rr->compute($project),
                'history' => \App\Models\RevenueRecognition::where('product_id', $project->id)->latest('id')->limit(6)->get(),
            ];
            $purchaseLines = \App\Models\PurchaseOrderItem::whereHas('purchaseOrder', fn ($q) => $q->where('product_id', $project->id)->whereNotIn('status', ['draft', 'cancelled']))
                ->with('purchaseOrder')->orderBy('id')->get();
            $costEntries = \App\Models\ProjectCostEntry::where('product_id', $project->id)->with(['translations', 'boqItem'])->latest('entry_date')->latest('id')->limit(100)->get();
        }

        $claimsTab = $tab === 'claims' ? FacilityContractsController::tabData($project) : null;
        $cpm = $tab === 'schedule' && $phases->isNotEmpty() ? app(\App\Services\ContractClaimsService::class)->criticalPath($project) : null;
        // Task deadlines of the project, shown as milestones on the Gantt chart
        $ganttTasks = $cpm && $cpm['rows'] ? \App\Models\Task::where('product_id', $project->id)->whereNotNull('deadline')
            ->with('translations')->orderBy('deadline')->limit(300)->get() : collect();

        return view('facility.projects.commercial', compact(
            'claimsTab', 'cpm', 'ganttTasks', 'costs', 'recognition', 'purchaseLines', 'costEntries',
            'sourceQuote', 'advances', 'guarantees', 'importPreview', 'importToken', 'dailyQty',
            'project', 'tab', 'boq', 'certifiedQty', 'summary', 'certificates', 'variations',
            'subcontracts', 'phases', 'schedule', 'contracts', 'retention'
        ));
    }

    // ------------------------------------------------------------------ BOQ

    public function importQuote(Product $project)
    {
        $this->project($project);
        $quote = $this->svc->sourceQuote($project);
        abort_unless($quote, 404);
        $n = $this->svc->importQuoteItems($project, $quote);

        return $this->back($project, 'boq', $n ? __('تم نقل بنود عرض السعر إلى جدول الكميات') . ' (' . $n . ')' : __('جدول الكميات يحتوي بنودا من قبل'));
    }

    /** Excel / CSV / pasted cells → a checked preview, row by row. Nothing is saved yet. */
    public function previewBoqImport(Request $request, Product $project, \App\Services\BoqImportService $import)
    {
        $this->project($project);
        $request->validate([
            'file' => 'required_without:paste|nullable|file|max:5120|mimes:xlsx,xls,csv,txt',
            'paste' => 'required_without:file|nullable|string|max:500000',
        ], ['file.required_without' => __('ارفع ملف Excel أو الصق الخلايا')]);
        try {
            $matrix = $request->hasFile('file') ? $import->readFile($request->file('file')) : $import->readText((string) $request->input('paste'));
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => __('تعذرت قراءة الملف — احفظه بصيغة xlsx أو csv وحاول مرة أخرى')]);
        }
        $result = $import->check($project, $matrix);
        if (!$result['rows']) {
            return back()->withErrors(['file' => __('الملف فارغ')]);
        }
        $token = $import->remember((int) $request->user()->id, $project, $result);

        return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'boq', 'import' => $token]);
    }

    public function confirmBoqImport(Request $request, Product $project, \App\Services\BoqImportService $import)
    {
        $this->project($project);
        $data = $request->validate(['token' => 'required|string|max:40', 'only_valid' => 'nullable|boolean']);
        $preview = $import->recall((int) $request->user()->id, $project, $data['token']);
        if (!$preview) {
            return back()->withErrors(['file' => __('انتهت صلاحية المعاينة — ارفع الملف مرة أخرى')]);
        }
        try {
            $n = $import->import($project, $preview['rows'], $request->boolean('only_valid'));
        } catch (\DomainException $e) {
            return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'boq', 'import' => $data['token']])->withErrors(['file' => $e->getMessage()]);
        }
        $import->forget((int) $request->user()->id, $project, $data['token']);

        return $this->back($project, 'boq', __('تم استيراد بنود جدول الكميات') . ' (' . $n . ')');
    }

    /** An empty sheet with the expected headers. */
    public function boqImportTemplate(Product $project)
    {
        $this->project($project);
        $csv = "\xEF\xBB\xBF" . implode(',', ['رقم البند', 'وصف البند', 'الوحدة', 'الكمية', 'سعر الوحدة']) . "\n" . implode(',', ['1.1', 'خرسانة مسلحة للقواعد', 'م3', '120', '950']) . "\n";

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="boq-template.csv"']);
    }

    public function storeBoq(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['description']), [
            'code' => 'nullable|string|max:30',
            'description' => 'required_without:translations|nullable|string|max:500',
            'unit' => ['required', Rule::in(BoqItem::UNITS)],
            // A change-order line may be negative: an omission that reduces the contract value
            'quantity' => $request->filled('variation_order_id') ? 'required|numeric|not_in:0' : 'required|numeric|min:0',
            'unit_rate' => 'required|numeric|min:0',
            'variation_order_id' => 'nullable|integer',
        ]));
        $voId = isset($data['variation_order_id'])
            ? VariationOrder::where('product_id', $project->id)->where('status', 'draft')->whereKey($data['variation_order_id'])->value('id')
            : null;

        abort_if(isset($data['variation_order_id']) && !$voId, 422, __('أمر التغيير غير متاح لإضافة بنود'));

        $item = BoqItem::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'variation_order_id' => $voId,
            'code' => $data['code'] ?? null,
            'unit' => $data['unit'],
            'quantity' => $data['quantity'],
            'unit_rate' => $data['unit_rate'],
            'sort' => (int) BoqItem::where('product_id', $project->id)->max('sort') + 1,
        ]);
        \App\Support\Translations::syncFromRequest($item, $request, ['description'], 'description');
        if ($voId) {
            VariationOrder::find($voId)->recalc();
        }

        return $this->back($project, $voId ? 'variations' : 'boq', __('تمت إضافة البند'));
    }

    public function updateBoq(Request $request, Product $project, BoqItem $item)
    {
        $this->project($project);
        abort_unless($item->product_id === $project->id, 404);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['description']), [
            'code' => 'nullable|string|max:30',
            'description' => 'required_without:translations|nullable|string|max:500',
            'unit' => ['required', Rule::in(BoqItem::UNITS)],
            'quantity' => $item->variation_order_id ? 'required|numeric|not_in:0' : 'required|numeric|min:0',
            'unit_rate' => 'required|numeric|min:0',
        ]));
        // Quantity can't go below what is already certified
        $certified = $this->svc->certifiedQty($item);
        abort_if((float) $data['quantity'] >= 0 && (float) $data['quantity'] < $certified, 422, __('الكمية أقل من المعتمد في المستخلصات') . ' (' . $certified . ')');

        $item->update(collect($data)->except('description')->all());
        \App\Support\Translations::syncFromRequest($item, $request, ['description'], 'description');
        $item->variationOrder?->recalc();

        return $this->back($project, $item->variation_order_id ? 'variations' : 'boq', __('تم تحديث البند'));
    }

    public function destroyBoq(Product $project, BoqItem $item)
    {
        $this->project($project);
        abort_unless($item->product_id === $project->id, 404);
        abort_if($item->certificateItems()->exists(), 422, __('البند داخل في مستخلص ولا يمكن حذفه'));
        $vo = $item->variationOrder;
        $item->delete();
        $vo?->recalc();

        return $this->back($project, $vo ? 'variations' : 'boq', __('تم حذف البند'));
    }

    // ------------------------------------------------------------------ certificates (client)

    public function storeCertificate(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'contract_id' => 'nullable|integer',
            'period_from' => 'nullable|date',
            'period_to' => 'nullable|date',
            'retention_rate' => 'required|numeric|min:0|max:20',
            'qty' => 'required|array',
            'qty.*' => 'nullable|numeric|min:0',
        ]);
        \App\Support\CustomFields::validate($request, 'client_certificate', $project->facility_id);
        $contract = isset($data['contract_id']) ? Contract::where('product_id', $project->id)->find($data['contract_id']) : null;
        $qty = array_filter($data['qty'], fn ($v) => $v !== null && $v !== '');

        $cert = \Illuminate\Support\Facades\DB::transaction(function () use ($project, $contract, $qty, $data, $request) {
            $cert = $this->svc->createClientCertificate($project, $contract, $qty, (float) $data['retention_rate'], $data['period_from'] ?? null, $data['period_to'] ?? null);
            if ((float) $cert->gross_this <= 0) {
                $cert->delete();

                return null;
            }
            \App\Support\CustomFields::save($cert, $request->input('cf'));

            return $cert;
        });
        if (!$cert) {
            return back()->withErrors(__('لا توجد كميات جديدة منفذة عن المستخلص السابق.'));
        }

        return $this->back($project, 'certificates', __('تم إنشاء المستخلص كمسودة — راجعه واعتمده'));
    }

    public function approveCertificate(Product $project, PaymentCertificate $certificate)
    {
        $this->project($project);
        abort_unless($certificate->product_id === $project->id, 404);
        // Subcontractor certificates create a payable: above the member's limit they go up for approval
        if ($certificate->party !== 'client' && $certificate->status !== 'approved'
            && ($held = \App\Support\ApprovalChain::gate('subcontract_certificate', (float) $certificate->net_amount, $certificate, 'certificates.approve', ['project' => $project->id, 'certificate' => $certificate->id], [], __('مستخلص') . ' ' . $certificate->number . ' — ' . ($certificate->subcontract?->tr('subcontractor_name') ?? '')))) {
            return $held;
        }
        $this->svc->approve($certificate);
        if ($certificate->party === 'client' && \App\Services\ContractingService::developmentProject($project->id)) {
            return $this->back($project, 'certificates', __('تم اعتماد شهادة الإنجاز وتحديث نسبة إنجاز المشروع') . ' (' . (float) $certificate->fresh()->cumulative_percent . '%)');
        }

        return $this->back($project, $certificate->party === 'client' ? 'certificates' : 'subcontracts', __('تم اعتماد المستخلص وإصدار فاتورته'));
    }

    public function destroyCertificate(Product $project, PaymentCertificate $certificate)
    {
        $this->project($project);
        abort_unless($certificate->product_id === $project->id && $certificate->status === 'draft', 422);
        $party = $certificate->party;
        $certificate->delete();

        return $this->back($project, $party === 'client' ? 'certificates' : 'subcontracts', __('تم حذف مسودة المستخلص'));
    }

    public function releaseRetention(Request $request, Product $project)
    {
        $this->project($project);
        $sub = $request->filled('subcontract_id') ? Subcontract::where('product_id', $project->id)->findOrFail($request->subcontract_id) : null;
        $contract = $sub ? null : Contract::where('product_id', $project->id)->whereNotIn('status', ['cancelled', 'terminated'])->first();
        $cert = $this->svc->createRetentionRelease($project, $sub ? 'subcontractor' : 'client', $contract, $sub);
        abort_unless($cert, 422, __('لا يوجد ضمان محتجز للإفراج عنه'));

        return $this->back($project, $sub ? 'subcontracts' : 'certificates', __('تم تجهيز مستخلص الإفراج عن الضمان — اعتمده لإصدار فاتورته'));
    }

    // ------------------------------------------------------------------ advance payment

    public function issueAdvanceInvoice(Product $project, Contract $contract)
    {
        $this->project($project);
        abort_unless($contract->product_id === $project->id && $contract->facility_id === $project->facility_id, 404);
        abort_if(in_array($contract->status, ['cancelled', 'terminated'], true), 422, __('العقد ملغي'));
        $invoice = $this->svc->issueAdvanceInvoice($contract);

        return $this->back($project, 'advance', __('صدرت فاتورة الدفعة المقدمة') . ' ' . $invoice->invoice_number);
    }

    // ------------------------------------------------------------------ variation orders

    public function storeVariation(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['title', 'reason']), [
            'title' => 'required_without:translations|nullable|string|max:255',
            'reason' => 'nullable|string|max:2000',
            'time_impact_days' => 'nullable|integer|min:0|max:3650',
        ]));
        $vo = VariationOrder::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'contract_id' => Contract::where('product_id', $project->id)->whereNotIn('status', ['cancelled', 'terminated'])->value('id'),
            'number' => (int) VariationOrder::where('product_id', $project->id)->max('number') + 1,
            'time_impact_days' => $data['time_impact_days'] ?? 0,
            'created_by' => Auth::id(),
        ]);
        \App\Support\Translations::syncFromRequest($vo, $request, ['title', 'reason'], 'title');

        return $this->back($project, 'variations', __('تم إنشاء أمر التغيير — أضف بنوده ثم اعتمده'));
    }

    public function decideVariation(Request $request, Product $project, VariationOrder $variation)
    {
        $this->project($project);
        abort_unless($variation->product_id === $project->id && $variation->status === 'draft', 422);
        $request->validate(['decision' => 'required|in:approved,rejected']);
        if ($request->decision === 'approved'
            && ($held = \App\Support\ApprovalChain::gate('variation_order', abs((float) $variation->amount), $variation, 'variations.decide', ['project' => $project->id, 'variation' => $variation->id], ['decision' => 'approved'], __('أمر تغيير') . ' ' . $variation->number))) {
            return $held;
        }
        $request->decision === 'approved'
            ? $this->svc->approveVariation($variation)
            : $variation->update(['status' => 'rejected']);

        $msg = (float) $variation->fresh()->amount < 0 ? __('تم اعتماد أمر التغيير وخصم من قيمة العقد') : __('تم اعتماد أمر التغيير وأضيف لقيمة العقد');
        return $this->back($project, 'variations', $request->decision === 'approved' ? $msg : __('تم رفض أمر التغيير'));
    }

    // ------------------------------------------------------------------ subcontracts

    public function storeSubcontract(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['subcontractor_name', 'scope']), [
            'subcontractor_name' => 'required_without:translations|nullable|string|max:255',
            'scope' => 'required_without:translations|nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'value' => 'required|numeric|min:0',
            'retention_rate' => 'required|numeric|min:0|max:20',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'boq_item_id' => ['nullable', 'integer', Rule::exists('boq_items', 'id')->where('product_id', $project->id)],
        ]));
        \App\Support\CustomFields::validate($request, 'subcontract', $project->facility_id);
        \Illuminate\Support\Facades\DB::transaction(function () use ($project, $data, $request) {
            $sub = Subcontract::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'boq_item_id' => $data['boq_item_id'] ?? null,
                'phone' => $data['phone'] ?? null,
                'value' => $data['value'],
                'retention_rate' => $data['retention_rate'],
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
            ]);
            \App\Support\Translations::syncFromRequest($sub, $request, ['subcontractor_name', 'scope'], 'subcontractor_name');
            \App\Support\CustomFields::save($sub, $request->input('cf'));
        });

        return $this->back($project, 'subcontracts', __('تمت إضافة مقاول الباطن'));
    }

    public function storeSubcontractCertificate(Request $request, Product $project, Subcontract $subcontract)
    {
        $this->project($project);
        abort_unless($subcontract->product_id === $project->id, 404);
        $data = $request->validate([
            'cumulative_percent' => 'required|numeric|min:0|max:100',
            'period_from' => 'nullable|date',
            'period_to' => 'nullable|date',
        ]);
        $cert = $this->svc->createSubcontractCertificate($subcontract, (float) $data['cumulative_percent'], $data['period_from'] ?? null, $data['period_to'] ?? null);
        if ((float) $cert->gross_this <= 0) {
            $cert->delete();

            return back()->withErrors(__('النسبة لازم تكون أعلى من المستخلص السابق.'));
        }

        return $this->back($project, 'subcontracts', __('تم إنشاء مستخلص مقاول الباطن كمسودة'));
    }

    // ------------------------------------------------------------------ schedule

    public function storePhase(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'weight' => 'nullable|integer|min:1|max:100',
        ]));
        $phase = ProjectPhase::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'weight' => $data['weight'] ?? 1,
            'sort' => (int) ProjectPhase::where('product_id', $project->id)->max('sort') + 1,
        ]);
        \App\Support\Translations::syncFromRequest($phase, $request, ['name']);

        return $this->back($project, 'schedule', __('تمت إضافة المرحلة'));
    }

    public function updatePhase(Request $request, Product $project, ProjectPhase $phase)
    {
        $this->project($project);
        abort_unless($phase->product_id === $project->id, 404);
        $data = $request->validate([
            'progress' => 'required|integer|min:0|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);
        $phase->update(array_filter($data, fn ($v) => $v !== null));

        return $this->back($project, 'schedule', __('تم تحديث المرحلة'));
    }

    public function destroyPhase(Product $project, ProjectPhase $phase)
    {
        $this->project($project);
        abort_unless($phase->product_id === $project->id, 404);
        $phase->delete();

        return $this->back($project, 'schedule', __('تم حذف المرحلة'));
    }
}

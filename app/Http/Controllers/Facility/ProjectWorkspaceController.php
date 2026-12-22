<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DailyReportLabour;
use App\Models\Facility;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectMember;
use App\Models\ProjectPhase;
use App\Models\Subcontract;
use App\Models\VariationOrder;
use App\Models\WorkspaceActivity;
use App\Models\WorkspaceCorrespondence;
use App\Models\WorkspaceDocument;
use App\Models\WorkspaceDocumentRevision;
use App\Models\WorkspaceRfi;
use App\Services\ProjectWorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** مساحة المشروع المشتركة: المقاول الرئيسي ومقاولو الباطن والاستشاريون على مشروع واحد، كل بدفاتره وأسعاره. */
class ProjectWorkspaceController extends Controller
{
    public function __construct(private ProjectWorkspaceService $ws)
    {
    }

    private function fid(): int
    {
        return (int) Auth::user()->facilities()->firstOrFail()->id;
    }

    private function attempt(callable $fn, string $success)
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }

    private function projectOf($model): Product
    {
        return Product::withoutGlobalScopes()->findOrFail($model->product_id);
    }

    public function index()
    {
        $fid = $this->fid();
        $data = $this->ws->projectsFor($fid);
        $ownProjects = Product::where('facility_id', $fid)->projects()->latest('id')->limit(200)->get();
        $partnerCounts = ProjectMember::whereIn('product_id', $ownProjects->pluck('id'))
            ->where('status', 'active')->groupBy('product_id')
            ->selectRaw('product_id, COUNT(*) as c')->pluck('c', 'product_id');

        return view('facility.workspace.index', $data + compact('ownProjects', 'partnerCounts'));
    }

    public function show(Request $request, Product $project)
    {
        $fid = $this->fid();
        $access = $this->ws->authorize($project, $fid);
        $isHost = $access === 'host';
        $tab = $request->query('tab', 'overview');
        $data = compact('project', 'access', 'isHost', 'tab', 'fid');
        $data['parties'] = $this->ws->parties($project, $access);
        $data['members'] = $isHost ? ProjectMember::with(['member', 'subcontract.translations'])->where('product_id', $project->id)->latest('id')->get() : collect();
        $data['dashboard'] = $isHost ? $this->ws->dashboard($project) : null;
        $data['subcontracts'] = $isHost
            ? Subcontract::with('translations')->where('product_id', $project->id)->get()
            : $this->ws->memberSubcontracts($project, $fid);
        $subIds = $data['subcontracts']->pluck('id');
        $data['variations'] = VariationOrder::with('translations')->whereIn('subcontract_id', $subIds)->latest('id')->get();
        $data['certificates'] = PaymentCertificate::where('product_id', $project->id)->whereIn('subcontract_id', $subIds)
            ->when(!$isHost, fn ($q) => $q->where('submitted_by_facility_id', $fid))->latest('id')->get();
        $data['rfis'] = $this->ws->visibleRfis($project, $access, $fid);
        $data['letters'] = $this->ws->visibleCorrespondence($project, $access, $fid);
        $data['documents'] = $this->ws->visibleDocuments($project, $access, $fid);
        $data['schedule'] = $this->ws->schedule($project, $access, $fid);
        $data['reports'] = \App\Models\DailyReport::with('translations')->withSum('labour', 'workers')->where('product_id', $project->id)
            ->when($isHost, fn ($q) => $q->where('submitted_by_facility_id', '>', 0), fn ($q) => $q->where('submitted_by_facility_id', $fid))
            ->latest('report_date')->limit(60)->get();
        $data['incidents'] = \App\Models\SafetyIncident::with('translations')->where('product_id', $project->id)
            ->when($isHost, fn ($q) => $q->whereNotNull('submitted_by_facility_id'), fn ($q) => $q->where('submitted_by_facility_id', $fid))
            ->latest('occurred_at')->limit(60)->get();
        $data['activity'] = WorkspaceActivity::with(['facility', 'user'])->where('product_id', $project->id)
            ->when(!$isHost, fn ($q) => $q->where('facility_id', $fid))->latest('id')->limit(100)->get();
        // BOQ lines a member may report quantities on: its own subcontract lines, description and unit only (no prices)
        $data['boqLines'] = \App\Models\BoqItem::with('translations')->whereIn('id', $data['subcontracts']->pluck('boq_item_id')->filter())->get(['id', 'code', 'unit']);
        $data['facilityNames'] = Facility::whereIn('id', collect([$project->facility_id])->merge($data['parties']->pluck('id'))->merge($data['members']->pluck('member_facility_id')))->pluck('name', 'id');

        return view('facility.workspace.show', $data);
    }

    // ───────── membership

    public function invite(Request $request, Product $project)
    {
        $fid = $this->fid();
        $this->ws->assertHost($project, $fid);
        $data = $request->validate([
            'member' => 'required|string|max:120',
            'role' => ['required', Rule::in(array_keys(ProjectMember::roleLabels()))],
            'modules' => 'nullable|array',
            'modules.*' => [Rule::in(ProjectMember::MODULES)],
            'subcontract_id' => ['nullable', Rule::exists('subcontracts', 'id')->where('product_id', $project->id)],
            'message' => 'nullable|string|max:1000',
            'invite_email' => 'nullable|email',
        ]);
        // the company is found by its platform id, its link name (slug) or its exact name
        $member = Facility::where('id', ctype_digit($data['member']) ? (int) $data['member'] : 0)->orWhere('slug', $data['member'])->orWhere('name', $data['member'])->first();
        if (!$member && mb_strlen(trim($data['member'])) >= 3) {
            // part of the name, when it points to one company only
            $like = Facility::where('id', '!=', $fid)->where('name', 'like', '%' . addcslashes(trim($data['member']), '%_\\') . '%')->limit(2)->get();
            if ($like->count() > 1) {
                return back()->withInput()->with('error', __('أكثر من شركة تطابق هذا الاسم — اكتب الاسم كاملا أو رقم الشركة في المنصة'));
            }
            $member = $like->first();
        }
        if (!$member) {
            return back()->withInput()->with('error', __('لم نجد شركة بهذا الاسم أو الرقم في المنصة'));
        }

        return $this->attempt(fn () => $this->ws->invite($project, $fid, (int) $member->id, $data['role'], $data['modules'] ?? [], $data['subcontract_id'] ?? null, $data['message'] ?? null, $data['invite_email'] ?? null),
            __('تم إرسال الدعوة إلى') . ' ' . $member->name);
    }

    public function respondInvitation(Request $request, ProjectMember $member)
    {
        $accept = $request->input('decision') === 'accept';
        $this->ws->respondInvitation($member, $this->fid(), $accept);

        return $accept ? redirect()->route('facility.workspace.show', $member->product_id)->with('success', __('انضممت إلى مساحة المشروع'))
            : back()->with('success', __('تم رفض الدعوة'));
    }

    public function removeMember(ProjectMember $member)
    {
        $this->ws->removeMember($member, $this->fid());

        return back()->with('success', __('تمت إزالة الشركة من المشروع'));
    }

    // ───────── subcontracts, variations, certificates

    public function respondSubcontract(Request $request, Subcontract $subcontract)
    {
        $data = $request->validate(['decision' => 'required|in:accept,reject', 'note' => 'nullable|string|max:1000']);

        return $this->attempt(fn () => $this->ws->respondSubcontract($subcontract, $this->fid(), $data['decision'] === 'accept', $data['note'] ?? null), __('تم تسجيل ردك على عقد الباطن'));
    }

    public function issueVariation(Request $request, Subcontract $subcontract)
    {
        $data = $request->validate(['amount' => 'required|numeric', 'days' => 'nullable|integer|min:-365|max:3650', 'description' => 'required|string|max:255']);

        return $this->attempt(fn () => $this->ws->issueSubcontractVariation($subcontract, $this->fid(), (float) $data['amount'], (int) ($data['days'] ?? 0), $data['description']), __('أرسل أمر التغيير لمقاول الباطن'));
    }

    public function respondVariation(Request $request, VariationOrder $variation)
    {
        $data = $request->validate(['decision' => 'required|in:accept,reject', 'note' => 'nullable|string|max:1000']);

        return $this->attempt(fn () => $this->ws->respondVariation($variation, $this->fid(), $data['decision'] === 'accept', $data['note'] ?? null), __('تم تسجيل ردك على أمر التغيير'));
    }

    public function submitCertificate(Request $request, Subcontract $subcontract)
    {
        $data = $request->validate([
            'cumulative_percent' => 'required|numeric|min:0.01|max:100',
            'period_from' => 'nullable|date',
            'period_to' => 'nullable|date|after_or_equal:period_from',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|max:20480|mimes:pdf,jpg,jpeg,png,xlsx,xls,docx,doc,dwg,zip',
        ]);

        return $this->attempt(fn () => $this->ws->submitCertificate($subcontract, $this->fid(), (float) $data['cumulative_percent'], $data['period_from'] ?? null, $data['period_to'] ?? null, $request->file('files', [])),
            __('تم تقديم المستخلص للمقاول الرئيسي'));
    }

    public function reviewCertificate(Request $request, PaymentCertificate $certificate)
    {
        $data = $request->validate(['decision' => 'required|in:approve,return', 'note' => 'nullable|required_if:decision,return|string|max:1000'], ['note.required_if' => __('اكتب سبب الإرجاع')]);
        $fid = $this->fid();
        if ($data['decision'] === 'return') {
            return $this->attempt(fn () => $this->ws->returnCertificate($certificate, $fid, $data['note']), __('أعيد المستخلص لمقاول الباطن'));
        }

        return $this->attempt(fn () => $this->ws->approveCertificate($certificate, $fid), __('اعتمد المستخلص وسجل قيد في دفاتر الطرفين'));
    }

    // ───────── RFIs and correspondence

    public function storeRfi(Request $request, Product $project)
    {
        $fid = $this->fid();
        $this->ws->authorize($project, $fid, 'rfis');
        $data = $request->validate(\App\Support\Translations::rules(['subject', 'question']) + [
            'to_facility_id' => 'required|integer',
            'subject' => 'required_without:translations|nullable|string|max:255',
            'question' => 'required_without:translations|nullable|string|max:5000',
            'discipline' => 'nullable|string|max:30',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'due_date' => 'nullable|date|after_or_equal:today',
        ]);
        $data['subject'] ??= collect($data['translations'] ?? [])->pluck('subject')->filter()->first();
        $data['question'] ??= collect($data['translations'] ?? [])->pluck('question')->filter()->first();
        \App\Support\CustomFields::validate($request, 'workspace_rfi', $fid);

        return $this->attempt(function () use ($project, $fid, $data, $request) {
            $rfi = $this->ws->createRfi($project, $fid, (int) $data['to_facility_id'], $data);
            \App\Support\Translations::sync($rfi, $request->input('translations'), ['subject', 'question']);
            \App\Support\CustomFields::save($rfi, $request->input('cf'));
        }, __('تم إرسال طلب الاستيضاح'));
    }

    public function answerRfi(Request $request, WorkspaceRfi $rfi)
    {
        $data = $request->validate(\App\Support\Translations::rules(['answer']) + ['answer' => 'required_without:translations|nullable|string|max:5000']);
        $data['answer'] ??= collect($data['translations'] ?? [])->pluck('answer')->filter()->first();
        $this->ws->authorize($this->projectOf($rfi), $this->fid(), 'rfis');

        return $this->attempt(function () use ($rfi, $data, $request) {
            $this->ws->answerRfi($rfi, $this->fid(), $data['answer']);
            \App\Support\Translations::merge($rfi, $request->input('translations'), ['answer']);
        }, __('تم الرد على طلب الاستيضاح'));
    }

    public function closeRfi(WorkspaceRfi $rfi)
    {
        $this->ws->authorize($this->projectOf($rfi), $this->fid(), 'rfis');

        return $this->attempt(fn () => $this->ws->closeRfi($rfi, $this->fid()), __('أغلق طلب الاستيضاح'));
    }

    public function sendLetter(Request $request, Product $project)
    {
        $fid = $this->fid();
        $this->ws->authorize($project, $fid, 'correspondence');
        $data = $request->validate(\App\Support\Translations::rules(['subject', 'body']) + [
            'to_facility_id' => 'required|integer',
            'type' => ['required', Rule::in(array_keys(WorkspaceCorrespondence::typeLabels()))],
            'subject' => 'required_without:translations|nullable|string|max:255',
            'body' => 'nullable|string|max:10000',
            'response_due' => 'nullable|date',
            'reply_to_id' => 'nullable|integer',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|max:20480|mimes:pdf,jpg,jpeg,png,xlsx,xls,docx,doc,dwg,zip',
        ]);
        $data['subject'] ??= collect($data['translations'] ?? [])->pluck('subject')->filter()->first();
        $data['body'] ??= collect($data['translations'] ?? [])->pluck('body')->filter()->first();
        \App\Support\CustomFields::validate($request, 'workspace_correspondence', $fid);

        return $this->attempt(function () use ($project, $fid, $data, $request) {
            $letter = $this->ws->send($project, $fid, (int) $data['to_facility_id'], $data);
            \App\Support\Translations::sync($letter, $request->input('translations'), ['subject', 'body']);
            \App\Support\CustomFields::save($letter, $request->input('cf'));
            foreach ($request->file('files', []) as $file) {
                $this->ws->upload($project, $fid, $file, $letter->number . ' — ' . $file->getClientOriginalName(), $letter->number, null, 'host', 'correspondence', $letter->id);
            }
        }, __('تم إرسال المراسلة'));
    }

    public function acknowledge(WorkspaceCorrespondence $letter)
    {
        $this->ws->authorize($this->projectOf($letter), $this->fid(), 'correspondence');
        $this->ws->acknowledge($letter, $this->fid());

        return back()->with('success', __('تم تأكيد الاستلام'));
    }

    // ───────── documents

    public function uploadDocument(Request $request, Product $project)
    {
        $fid = $this->fid();
        $this->ws->authorize($project, $fid, 'documents');
        $data = $request->validate(\App\Support\Translations::rules(['title']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'code' => 'nullable|string|max:60',
            'discipline' => 'nullable|string|max:30',
            'visibility' => 'nullable|in:all,host',
            'file' => 'required|file|max:51200',
        ]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        \App\Support\CustomFields::validate($request, 'workspace_document', $fid);

        return $this->attempt(function () use ($project, $fid, $data, $request) {
            $doc = $this->ws->upload($project, $fid, $request->file('file'), $data['title'], $data['code'] ?? null, $data['discipline'] ?? null, $data['visibility'] ?? 'all');
            \App\Support\Translations::sync($doc, $request->input('translations'), ['title']);
            \App\Support\CustomFields::save($doc, $request->input('cf'));
        }, __('تم رفع المستند'));
    }

    public function revise(Request $request, WorkspaceDocument $document)
    {
        $fid = $this->fid();
        $this->ws->authorize($this->projectOf($document), $fid, 'documents');
        $data = $request->validate(['file' => 'required|file|max:51200', 'note' => 'nullable|string|max:500']);

        return $this->attempt(fn () => $this->ws->addRevision($document, $fid, $request->file('file'), $data['note'] ?? null), __('تم رفع إصدار جديد'));
    }

    public function reviewRevision(Request $request, WorkspaceDocumentRevision $revision)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:500']);

        return $this->attempt(fn () => $this->ws->reviewRevision($revision, $this->fid(), $data['decision'] === 'approve', $data['note'] ?? null), __('تمت مراجعة الإصدار'));
    }

    public function download(WorkspaceDocumentRevision $revision)
    {
        $doc = $revision->document;
        $fid = $this->fid();
        $access = $this->ws->authorize($this->projectOf($doc), $fid, 'documents');
        abort_unless($this->ws->canSeeDocument($doc, $access, $fid), 404);
        abort_unless(Storage::disk('local')->exists($revision->path), 404);

        return Storage::disk('local')->download($revision->path, $revision->original_name);
    }

    // ───────── schedule and site

    public function assignPhase(Request $request, ProjectPhase $phase)
    {
        $data = $request->validate(['facility_id' => 'nullable|integer']);

        return $this->attempt(fn () => $this->ws->assignPhase($phase, $this->fid(), $data['facility_id'] ?? null), __('تم إسناد المرحلة'));
    }

    public function phaseProgress(Request $request, ProjectPhase $phase)
    {
        $data = $request->validate(['progress' => 'required|integer|min:0|max:100']);
        $this->ws->updatePhaseProgress($phase, $this->fid(), (int) $data['progress']);

        return back()->with('success', __('تم تحديث نسبة الإنجاز'));
    }

    public function submitDaily(Request $request, Product $project)
    {
        $data = $request->validate(\App\Support\Translations::rules(['work_done', 'obstacles', 'notes'], false) + [
            'report_date' => 'required|date|before_or_equal:today',
            'weather' => ['nullable', Rule::in(\App\Models\DailyReport::WEATHER)],
            'work_hours' => 'nullable|numeric|between:0,24',
            'work_stopped' => 'nullable|boolean',
            'work_done' => 'nullable|string|max:5000',
            'obstacles' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:5000',
            'labour' => 'nullable|array',
            'labour.*.trade' => ['nullable', Rule::in(DailyReportLabour::TRADES)],
            'labour.*.workers' => 'nullable|integer|min:0|max:5000',
            'labour.*.hours' => 'nullable|numeric|min:0|max:24',
            'progress' => 'nullable|array',
            'progress.*.boq_item_id' => 'nullable|integer',
            'progress.*.quantity' => 'nullable|numeric|min:0',
        ]);

        return $this->attempt(function () use ($project, $data, $request) {
            $report = $this->ws->submitDailyReport($project, $this->fid(), $data);
            \App\Support\Translations::sync($report, $request->input('translations'), ['work_done', 'obstacles', 'notes'], [], false);
        }, __('تم تقديم التقرير اليومي للمقاول الرئيسي'));
    }

    public function reportSafety(Request $request, Product $project)
    {
        $data = $request->validate(\App\Support\Translations::rules(['title', 'description']) + [
            'occurred_at' => 'required|date|before_or_equal:now',
            'type' => 'required|in:near_miss,first_aid,medical,lost_time,property_damage,environmental,fatality',
            'severity' => 'nullable|in:low,medium,high,critical',
            'injured_count' => 'nullable|integer|min:0|max:1000',
            'lost_days' => 'nullable|integer|min:0|max:10000',
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
        ]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();

        return $this->attempt(function () use ($project, $data, $request) {
            $incident = $this->ws->reportSafety($project, $this->fid(), $data);
            \App\Support\Translations::sync($incident, $request->input('translations'), ['title', 'description']);
        }, __('تم الإبلاغ عن الحادث'));
    }
}

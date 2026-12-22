<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\DailyReport;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectMember;
use App\Models\ProjectPhase;
use App\Models\SafetyIncident;
use App\Models\Subcontract;
use App\Models\VariationOrder;
use App\Models\WorkspaceActivity;
use App\Models\WorkspaceCorrespondence;
use App\Models\WorkspaceDocument;
use App\Models\WorkspaceDocumentRevision;
use App\Models\WorkspaceRfi;
use App\Support\ContractingLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Shared project workspace between the main contractor (host = the project's company) and the companies it invites.
 *
 * Isolation rules, enforced here and not only in the screens:
 *  - A company reaches a project only as its host or as an active member.
 *  - A member sees only what concerns it: RFIs and correspondence it sent or received, documents shared with all members
 *    or its own, the phases assigned to it, its own reports and certificates. It never sees another member's records,
 *    the host's BOQ prices, client contract values or anyone's ledger.
 *  - Each company posts only to its own books. On an approved subcontractor certificate the host posts its payable side
 *    and the subcontractor's revenue side is posted in the subcontractor's own books, both exactly once, linked to each other.
 */
class ProjectWorkspaceService
{
    public function __construct(private ContractingService $contracting)
    {
    }

    // ───────────────────────── Access ─────────────────────────

    /** 'host', the active membership, or null (no access). */
    public function access(Product $project, int $facilityId): string|ProjectMember|null
    {
        if ((int) $project->facility_id === $facilityId) {
            return 'host';
        }

        return ProjectMember::where('product_id', $project->id)->where('member_facility_id', $facilityId)->where('status', 'active')->first();
    }

    public function authorize(Product $project, int $facilityId, ?string $module = null): string|ProjectMember
    {
        $access = $this->access($project, $facilityId);
        if (!$access) {
            abort(404);
        }
        if ($module && $access instanceof ProjectMember && !$access->allows($module)) {
            abort(403, __('هذا القسم خارج نطاق صلاحيتك في المشروع'));
        }

        return $access;
    }

    public function assertHost(Product $project, int $facilityId): void
    {
        if ((int) $project->facility_id !== $facilityId) {
            abort(403, __('هذا الإجراء للمقاول الرئيسي فقط'));
        }
    }

    /** Projects this company hosts with members, and projects it joined. */
    public function projectsFor(int $facilityId): array
    {
        $hostedIds = ProjectMember::where('host_facility_id', $facilityId)->distinct()->pluck('product_id');
        $hosted = Product::whereIn('id', $hostedIds)->orWhere(fn ($q) => $q->where('facility_id', $facilityId)->whereIn('id', Subcontract::where('facility_id', $facilityId)->select('product_id')))->get();
        $joined = ProjectMember::with(['project', 'host'])->where('member_facility_id', $facilityId)->where('status', 'active')->get();
        $invitations = ProjectMember::with(['project', 'host'])->where('member_facility_id', $facilityId)->where('status', 'invited')->get();

        return compact('hosted', 'joined', 'invitations');
    }

    public function log(Product $project, int $facilityId, string $subjectType, ?int $subjectId, string $action, array $details = []): void
    {
        WorkspaceActivity::create([
            'product_id' => $project->id, 'facility_id' => $facilityId, 'user_id' => Auth::id(),
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'action' => $action, 'details' => $details ?: null,
        ]);
    }

    /** Companies a party may address: the host addresses any member, a member addresses the host only. */
    public function parties(Product $project, string|ProjectMember $access): Collection
    {
        if ($access === 'host') {
            return Facility::whereIn('id', ProjectMember::where('product_id', $project->id)->where('status', 'active')->pluck('member_facility_id'))->get();
        }

        return Facility::whereKey($project->facility_id)->get();
    }

    // ───────────────────────── Membership ─────────────────────────

    public function invite(Product $project, int $hostFacilityId, int $memberFacilityId, string $role, array $modules = [], ?int $subcontractId = null, ?string $message = null, ?string $email = null): ProjectMember
    {
        $this->assertHost($project, $hostFacilityId);
        if ($memberFacilityId === $hostFacilityId || !Facility::whereKey($memberFacilityId)->exists()) {
            throw new \DomainException(__('اختر شركة أخرى مسجلة في المنصة'));
        }
        if ($subcontractId && !Subcontract::where('product_id', $project->id)->whereKey($subcontractId)->exists()) {
            throw new \DomainException(__('عقد الباطن لا يتبع هذا المشروع'));
        }
        $existing = ProjectMember::where('product_id', $project->id)->where('member_facility_id', $memberFacilityId)->first();
        if ($existing && in_array($existing->status, ['invited', 'active'], true)) {
            throw new \DomainException(__('الشركة مدعوة أو عضو في المشروع مسبقا'));
        }
        $modules = array_values(array_intersect($modules ?: ProjectMember::MODULES, ProjectMember::MODULES));

        return DB::transaction(function () use ($project, $hostFacilityId, $memberFacilityId, $role, $modules, $subcontractId, $message, $email, $existing) {
            $member = $existing ?? new ProjectMember(['product_id' => $project->id, 'member_facility_id' => $memberFacilityId]);
            $member->fill([
                'host_facility_id' => $hostFacilityId, 'role' => $role, 'subcontract_id' => $subcontractId, 'scope' => ['modules' => $modules],
                'status' => 'invited', 'message' => $message, 'invite_email' => $email, 'invited_by' => Auth::id(), 'responded_by' => null, 'responded_at' => null,
            ])->save();
            if ($subcontractId) {
                Subcontract::whereKey($subcontractId)->update(['subcontractor_facility_id' => $memberFacilityId]);
                Subcontract::whereKey($subcontractId)->where('acceptance_status', 'internal')->update(['acceptance_status' => 'pending']);
            }
            $this->log($project, $hostFacilityId, 'member', $member->id, 'invited', ['facility_id' => $memberFacilityId, 'role' => $role, 'modules' => $modules]);

            return $member;
        });
    }

    public function respondInvitation(ProjectMember $member, int $facilityId, bool $accept): ProjectMember
    {
        if ((int) $member->member_facility_id !== $facilityId || $member->status !== 'invited') {
            abort(404);
        }
        $member->update(['status' => $accept ? 'active' : 'declined', 'responded_by' => Auth::id(), 'responded_at' => now()]);
        $this->log($member->project, $facilityId, 'member', $member->id, $accept ? 'joined' : 'declined');

        return $member;
    }

    public function removeMember(ProjectMember $member, int $hostFacilityId): void
    {
        $this->assertHost($member->project, $hostFacilityId);
        $member->update(['status' => 'removed']);
        $this->log($member->project, $hostFacilityId, 'member', $member->id, 'removed');
    }

    // ───────────────────────── Subcontracts and variations ─────────────────────────

    /** The member's own subcontracts on this project. */
    public function memberSubcontracts(Product $project, int $facilityId): Collection
    {
        return Subcontract::with('translations')->where('product_id', $project->id)->where('subcontractor_facility_id', $facilityId)->get();
    }

    public function respondSubcontract(Subcontract $sub, int $facilityId, bool $accept, ?string $note = null): Subcontract
    {
        if ((int) $sub->subcontractor_facility_id !== $facilityId) {
            abort(404);
        }
        if ($sub->acceptance_status !== 'pending') {
            throw new \DomainException(__('عقد الباطن ليس بانتظار ردك'));
        }
        $sub->update(['acceptance_status' => $accept ? 'accepted' : 'rejected', 'responded_by' => Auth::id(), 'responded_at' => now(), 'response_note' => $note]);
        $this->log($sub->project, $facilityId, 'subcontract', $sub->id, $accept ? 'accepted' : 'rejected', ['note' => $note]);

        return $sub;
    }

    /** A variation to a subcontract, waiting for the subcontractor's acceptance inside the platform. */
    public function issueSubcontractVariation(Subcontract $sub, int $hostFacilityId, float $amount, int $days, string $description): VariationOrder
    {
        $this->assertHost($sub->project, $hostFacilityId);
        if (!$sub->subcontractor_facility_id) {
            throw new \DomainException(__('مقاول الباطن ليس عضوا في المنصة'));
        }
        $vo = VariationOrder::create([
            'facility_id' => $sub->facility_id, 'product_id' => $sub->product_id, 'subcontract_id' => $sub->id,
            'number' => (int) VariationOrder::where('subcontract_id', $sub->id)->max('number') + 1,
            'status' => 'draft', 'acceptance_status' => 'pending', 'amount' => round($amount, 2), 'time_impact_days' => $days, 'created_by' => Auth::id(),
        ]);
        $vo->translations()->create(['locale' => app()->getLocale(), 'title' => $description, 'reason' => $description]);
        $this->log($sub->project, $hostFacilityId, 'variation', $vo->id, 'issued', ['amount' => $vo->amount, 'days' => $days]);

        return $vo;
    }

    public function respondVariation(VariationOrder $vo, int $facilityId, bool $accept, ?string $note = null): VariationOrder
    {
        $sub = $vo->subcontract_id ? Subcontract::find($vo->subcontract_id) : null;
        if (!$sub || (int) $sub->subcontractor_facility_id !== $facilityId) {
            abort(404);
        }
        if ($vo->acceptance_status !== 'pending') {
            throw new \DomainException(__('أمر التغيير ليس بانتظار ردك'));
        }
        DB::transaction(function () use ($vo, $sub, $accept, $note) {
            $vo->update(['acceptance_status' => $accept ? 'accepted' : 'rejected', 'status' => $accept ? 'approved' : 'rejected',
                'approved_at' => $accept ? now() : null, 'responded_by' => Auth::id(), 'responded_at' => now(), 'response_note' => $note]);
            if ($accept) {
                $sub->update(['value' => round((float) $sub->value + (float) $vo->amount, 2),
                    'end_date' => $sub->end_date && $vo->time_impact_days ? $sub->end_date->copy()->addDays((int) $vo->time_impact_days) : $sub->end_date]);
            }
        });
        $this->log($sub->project, $facilityId, 'variation', $vo->id, $accept ? 'accepted' : 'rejected', ['note' => $note]);

        return $vo->refresh();
    }

    // ───────────────────────── Subcontractor payment certificates ─────────────────────────

    /** The subcontractor submits its certificate (cumulative %) with its supporting documents. */
    public function submitCertificate(Subcontract $sub, int $facilityId, float $cumulativePercent, ?string $from, ?string $to, array $files = []): PaymentCertificate
    {
        if ((int) $sub->subcontractor_facility_id !== $facilityId) {
            abort(404);
        }
        if ($sub->acceptance_status !== 'accepted') {
            throw new \DomainException(__('اقبل عقد الباطن أولا قبل تقديم المستخلصات'));
        }
        if (PaymentCertificate::where('subcontract_id', $sub->id)->where('review_status', 'submitted')->exists()) {
            throw new \DomainException(__('لديك مستخلص قيد المراجعة على هذا العقد'));
        }
        $done = (float) PaymentCertificate::where('subcontract_id', $sub->id)->where('kind', 'progress')->where('status', 'approved')->max('cumulative_percent');
        if ($cumulativePercent <= $done || $cumulativePercent > 100) {
            throw new \DomainException(__('النسبة التراكمية يجب أن تزيد على آخر مستخلص معتمد') . ' (' . $done . '%)');
        }

        return DB::transaction(function () use ($sub, $facilityId, $cumulativePercent, $from, $to, $files) {
            // a returned certificate is replaced by the new submission (never posted, so nothing to reverse)
            PaymentCertificate::where('subcontract_id', $sub->id)->where('review_status', 'returned')->where('status', '!=', 'approved')->get()
                ->each(function ($old) {
                    WorkspaceDocument::where('attachable_type', 'certificate')->where('attachable_id', $old->id)->update(['attachable_id' => null]);
                    $old->items()->delete();
                    $old->delete();
                });
            $cert = $this->contracting->createSubcontractCertificate($sub, $cumulativePercent, $from, $to);
            $cert->update(['submitted_by_facility_id' => $facilityId, 'submitted_at' => now(), 'review_status' => 'submitted']);
            foreach ($files as $file) {
                $this->upload($sub->project, $facilityId, $file, __('مرفق مستخلص') . ' ' . $cert->number, null, null, 'host', 'certificate', $cert->id);
            }
            $this->log($sub->project, $facilityId, 'certificate', $cert->id, 'submitted', ['percent' => $cumulativePercent, 'net' => (float) $cert->net_amount]);

            return $cert->refresh();
        });
    }

    public function returnCertificate(PaymentCertificate $cert, int $hostFacilityId, string $note): PaymentCertificate
    {
        $project = Product::findOrFail($cert->product_id);
        $this->assertHost($project, $hostFacilityId);
        if ($cert->review_status !== 'submitted') {
            throw new \DomainException(__('المستخلص ليس قيد المراجعة'));
        }
        $cert->update(['review_status' => 'returned', 'review_note' => $note, 'reviewed_by' => Auth::id()]);
        $this->log($project, $hostFacilityId, 'certificate', $cert->id, 'returned', ['note' => $note]);

        return $cert;
    }

    /**
     * Approve a submitted subcontractor certificate. One balanced journal in each company's books, both or neither:
     *  - main contractor: Dr subcontract cost (+ retention), Dr input VAT / Cr subcontractor payable, Cr retention payable;
     *  - subcontractor:   Dr receivable (net + VAT), Dr retention receivable / Cr contract revenue (gross), Cr output VAT.
     */
    public function approveCertificate(PaymentCertificate $cert, int $hostFacilityId): PaymentCertificate
    {
        $project = Product::findOrFail($cert->product_id);
        $this->assertHost($project, $hostFacilityId);
        if ($cert->review_status !== 'submitted' || $cert->status === 'approved' || $cert->counterpart_journal_id) {
            throw new \DomainException(__('المستخلص ليس قيد المراجعة أو سبق اعتماده'));
        }
        $sub = Subcontract::findOrFail($cert->subcontract_id);
        $subFacilityId = (int) $sub->subcontractor_facility_id;
        if (!$subFacilityId || !ProjectMember::where('product_id', $project->id)->where('member_facility_id', $subFacilityId)->where('status', 'active')->exists()) {
            throw new \DomainException(__('مقاول الباطن ليس عضوا نشطا في المشروع'));
        }

        return DB::transaction(function () use ($cert, $project, $hostFacilityId, $sub, $subFacilityId) {
            $cert = $this->contracting->approve($cert);
            $hostJournals = \App\Models\AccountingEntry::where('facility_id', $hostFacilityId)
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('reference_type', 'payment_certificate')->where('reference_id', $cert->id))
                    ->orWhere(fn ($w) => $w->where('reference_type', 'invoice')->where('reference_id', $cert->invoice_id)))
                ->distinct()->pluck('journal_entry_id');
            if ($hostJournals->count() !== 1) {
                throw new \DomainException(__('تعذر ربط قيد المقاول الرئيسي بالمستخلص'));
            }
            $hostJournal = JournalEntry::findOrFail($hostJournals->first());

            // The subcontractor's side, in its own books
            $invoice = Invoice::find($cert->invoice_id);
            $net = (float) $cert->net_amount;
            $tax = (float) ($invoice?->tax_amount ?? 0);
            $retention = $cert->kind === 'progress' ? (float) $cert->retention_amount : 0.0;
            $isRelease = $cert->kind === 'retention_release';
            $revenue = $this->subRevenueAccount($subFacilityId);
            ChartOfAccount::ensure($subFacilityId, '1300', 'ذمم العملاء', 'Accounts receivable', 'asset', 'current_asset', 'debit');
            ChartOfAccount::ensure($subFacilityId, '1310', 'ضمان محتجز لدى العملاء', 'Retention receivable', 'asset', 'current_asset', 'debit');
            ChartOfAccount::ensure($subFacilityId, '2110', 'ضريبة القيمة المضافة المستحقة', 'Output VAT payable', 'liability', 'current_liability', 'credit');
            $label = 'MC-' . $project->id . '-' . $sub->id . '-' . str_pad((string) $cert->number, 2, '0', STR_PAD_LEFT) . ($isRelease ? '-RET' : '');
            $subInvoiceId = DB::table('invoices')->insertGetId([
                'invoice_number' => $label, 'invoice_type' => $isRelease ? 'retention' : 'progress_claim', 'amount' => $net, 'tax_rate' => $invoice?->tax_rate ?? 0,
                'tax_category' => $invoice?->tax_category ?? 'standard', 'tax_amount' => $tax, 'net_amount' => $net + $tax, 'remaining_amount' => $net + $tax,
                'paid_amount' => 0, 'due_date' => now()->addDays(30), 'status' => 'sent', 'facility_id' => $subFacilityId, 'created_by' => Auth::id(),
                'notes' => __('مستخلص معتمد من المقاول الرئيسي') . ' — ' . $project->title, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $lines = [['account_code' => '1300', 'debit' => $net + $tax]];
            if ($isRelease) {
                $lines[] = ['account_code' => '1310', 'credit' => $net];                // retention collected back
            } else {
                $lines[] = ['account_code' => '1310', 'debit' => $retention];
                $lines[] = ['account_code' => $revenue, 'credit' => round($net + $retention, 2)];
            }
            $lines[] = ['account_code' => '2110', 'credit' => $tax];
            $subJournal = JournalService::postLines($subFacilityId, now()->toDateString(), __('مستخلص معتمد من المقاول الرئيسي') . ' ' . $label, $lines,
                ['reference_type' => 'invoice', 'reference_id' => $subInvoiceId, 'source' => 'workspace', 'created_by' => Auth::id()]);

            $hostJournal->update(['counterpart_facility_id' => $subFacilityId, 'counterpart_journal_id' => $subJournal->id]);
            $subJournal->update(['counterpart_facility_id' => $hostFacilityId, 'counterpart_journal_id' => $hostJournal->id]);
            $cert->update(['review_status' => 'approved', 'reviewed_by' => Auth::id(), 'journal_entry_id' => $hostJournal->id,
                'counterpart_journal_id' => $subJournal->id, 'counterpart_invoice_id' => $subInvoiceId]);
            $this->log($project, $hostFacilityId, 'certificate', $cert->id, 'approved', ['net' => $net, 'tax' => $tax]);

            return $cert->refresh();
        });
    }

    private function subRevenueAccount(int $facilityId): string
    {
        if (ContractingLedger::isContractor($facilityId)) {
            ContractingLedger::ensureAll($facilityId);

            return ContractingLedger::code($facilityId, 'revenue');
        }
        ChartOfAccount::ensure($facilityId, '4300', 'إيرادات عقود المقاولات', 'Contract revenue', 'revenue', 'operating_revenue', 'credit');

        return '4300';
    }

    // ───────────────────────── RFIs and correspondence ─────────────────────────

    public function createRfi(Product $project, int $fromFacilityId, int $toFacilityId, array $data): WorkspaceRfi
    {
        $this->assertCanAddress($project, $fromFacilityId, $toFacilityId);

        return DB::transaction(function () use ($project, $fromFacilityId, $toFacilityId, $data) {
            $seq = (int) WorkspaceRfi::where('product_id', $project->id)->lockForUpdate()->max('seq') + 1;
            $rfi = WorkspaceRfi::create([
                'product_id' => $project->id, 'seq' => $seq, 'number' => 'RFI-' . $project->id . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'from_facility_id' => $fromFacilityId, 'to_facility_id' => $toFacilityId, 'subject' => $data['subject'], 'question' => $data['question'],
                'discipline' => $data['discipline'] ?? null, 'priority' => $data['priority'] ?? 'normal', 'due_date' => $data['due_date'] ?? now()->addDays(7)->toDateString(),
                'created_by' => Auth::id(),
            ]);
            $this->log($project, $fromFacilityId, 'rfi', $rfi->id, 'created', ['number' => $rfi->number, 'to' => $toFacilityId]);

            return $rfi;
        });
    }

    public function answerRfi(WorkspaceRfi $rfi, int $facilityId, string $answer): WorkspaceRfi
    {
        if ((int) $rfi->to_facility_id !== $facilityId) {
            abort(404);
        }
        if ($rfi->status !== 'open') {
            throw new \DomainException(__('طلب الاستيضاح ليس مفتوحا'));
        }
        $rfi->update(['answer' => $answer, 'status' => 'answered', 'answered_by' => Auth::id(), 'answered_at' => now()]);
        $this->log(Product::find($rfi->product_id), $facilityId, 'rfi', $rfi->id, 'answered');

        return $rfi;
    }

    public function closeRfi(WorkspaceRfi $rfi, int $facilityId): WorkspaceRfi
    {
        if ((int) $rfi->from_facility_id !== $facilityId) {
            abort(404);
        }
        $rfi->update(['status' => 'closed', 'closed_at' => now()]);
        $this->log(Product::find($rfi->product_id), $facilityId, 'rfi', $rfi->id, 'closed');

        return $rfi;
    }

    public function send(Product $project, int $fromFacilityId, int $toFacilityId, array $data): WorkspaceCorrespondence
    {
        $this->assertCanAddress($project, $fromFacilityId, $toFacilityId);
        $type = $data['type'] ?? 'letter';
        if ($type === 'instruction' && (int) $project->facility_id !== $fromFacilityId) {
            throw new \DomainException(__('تعليمات الموقع تصدر من المقاول الرئيسي فقط'));
        }
        if (!empty($data['reply_to_id'])) {
            $parent = WorkspaceCorrespondence::where('product_id', $project->id)->find($data['reply_to_id']);
            if (!$parent || !in_array($fromFacilityId, [(int) $parent->from_facility_id, (int) $parent->to_facility_id], true)) {
                abort(404);
            }
        }

        return DB::transaction(function () use ($project, $fromFacilityId, $toFacilityId, $data, $type) {
            $seq = (int) WorkspaceCorrespondence::where('product_id', $project->id)->where('type', $type)->lockForUpdate()->max('seq') + 1;
            $c = WorkspaceCorrespondence::create([
                'product_id' => $project->id, 'type' => $type, 'seq' => $seq,
                'number' => WorkspaceCorrespondence::PREFIX[$type] . '-' . $project->id . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'from_facility_id' => $fromFacilityId, 'to_facility_id' => $toFacilityId, 'reply_to_id' => $data['reply_to_id'] ?? null,
                'subject' => $data['subject'], 'body' => $data['body'] ?? null, 'response_due' => $data['response_due'] ?? null, 'created_by' => Auth::id(),
            ]);
            $this->log($project, $fromFacilityId, 'correspondence', $c->id, 'sent', ['number' => $c->number, 'to' => $toFacilityId]);

            return $c;
        });
    }

    public function acknowledge(WorkspaceCorrespondence $c, int $facilityId): WorkspaceCorrespondence
    {
        if ((int) $c->to_facility_id !== $facilityId) {
            abort(404);
        }
        if ($c->status === 'sent') {
            $c->update(['status' => 'acknowledged', 'acknowledged_by' => Auth::id(), 'acknowledged_at' => now()]);
            $this->log(Product::find($c->product_id), $facilityId, 'correspondence', $c->id, 'acknowledged');
        }

        return $c;
    }

    private function assertCanAddress(Product $project, int $from, int $to): void
    {
        $fromAccess = $this->access($project, $from);
        $toAccess = $this->access($project, $to);
        // members talk to the main contractor; the main contractor talks to any member
        if (!$fromAccess || !$toAccess || $from === $to || ($fromAccess !== 'host' && $toAccess !== 'host')) {
            throw new \DomainException(__('الجهة المرسل إليها ليست طرفا مسموحا في هذا المشروع'));
        }
    }

    /** Records a member may see: those it sent or received. The host sees all. */
    public function visibleRfis(Product $project, string|ProjectMember $access, int $facilityId)
    {
        return WorkspaceRfi::with(['fromFacility', 'toFacility'])->where('product_id', $project->id)
            ->when($access !== 'host', fn ($q) => $q->where(fn ($w) => $w->where('from_facility_id', $facilityId)->orWhere('to_facility_id', $facilityId)))
            ->orderByRaw("status = 'closed'")->orderByDesc('seq')->get();
    }

    public function visibleCorrespondence(Product $project, string|ProjectMember $access, int $facilityId)
    {
        return WorkspaceCorrespondence::with(['fromFacility', 'toFacility'])->where('product_id', $project->id)
            ->when($access !== 'host', fn ($q) => $q->where(fn ($w) => $w->where('from_facility_id', $facilityId)->orWhere('to_facility_id', $facilityId)))
            ->latest('id')->get();
    }

    // ───────────────────────── Documents ─────────────────────────

    public function upload(Product $project, int $facilityId, UploadedFile $file, string $title, ?string $code = null, ?string $discipline = null, string $visibility = 'all', ?string $attachableType = null, ?int $attachableId = null): WorkspaceDocument
    {
        $doc = WorkspaceDocument::create([
            'product_id' => $project->id, 'owner_facility_id' => $facilityId, 'code' => $code, 'title' => $title, 'discipline' => $discipline,
            'visibility' => $visibility === 'host' ? 'host' : 'all', 'attachable_type' => $attachableType, 'attachable_id' => $attachableId, 'created_by' => Auth::id(),
        ]);
        $this->addRevision($doc, $facilityId, $file, null);
        $this->log($project, $facilityId, 'document', $doc->id, 'uploaded', ['title' => $title]);

        return $doc->refresh();
    }

    public function addRevision(WorkspaceDocument $doc, int $facilityId, UploadedFile $file, ?string $note): WorkspaceDocumentRevision
    {
        $project = Product::findOrFail($doc->product_id);
        if ((int) $doc->owner_facility_id !== $facilityId && (int) $project->facility_id !== $facilityId) {
            abort(404);
        }

        return DB::transaction(function () use ($doc, $facilityId, $file, $note, $project) {
            $next = (int) WorkspaceDocumentRevision::where('workspace_document_id', $doc->id)->lockForUpdate()->max('revision') + 1;
            WorkspaceDocumentRevision::where('workspace_document_id', $doc->id)->whereIn('status', ['for_review', 'approved'])->update(['status' => 'superseded']);
            $path = $file->store('workspace/' . $project->id, 'local');
            $rev = WorkspaceDocumentRevision::create([
                'workspace_document_id' => $doc->id, 'revision' => $next, 'path' => $path, 'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(), 'size_bytes' => (int) $file->getSize(), 'note' => $note,
                'uploaded_by_facility_id' => $facilityId, 'uploaded_by' => Auth::id(),
            ]);
            $doc->update(['current_revision' => $next]);
            if ($next > 1) {
                $this->log($project, $facilityId, 'document', $doc->id, 'revised', ['revision' => $next]);
            }

            return $rev;
        });
    }

    public function reviewRevision(WorkspaceDocumentRevision $rev, int $hostFacilityId, bool $approve, ?string $note = null): WorkspaceDocumentRevision
    {
        $project = Product::findOrFail($rev->document->product_id);
        $this->assertHost($project, $hostFacilityId);
        if ($rev->status !== 'for_review') {
            throw new \DomainException(__('هذا الإصدار ليس للمراجعة'));
        }
        $rev->update(['status' => $approve ? 'approved' : 'rejected', 'review_note' => $note, 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
        $this->log($project, $hostFacilityId, 'document', $rev->workspace_document_id, $approve ? 'approved' : 'rejected', ['revision' => $rev->revision]);

        return $rev;
    }

    public function canSeeDocument(WorkspaceDocument $doc, string|ProjectMember $access, int $facilityId): bool
    {
        return $access === 'host' || (int) $doc->owner_facility_id === $facilityId || ($doc->visibility === 'all' && !$doc->attachable_type);
    }

    public function visibleDocuments(Product $project, string|ProjectMember $access, int $facilityId)
    {
        return WorkspaceDocument::with(['latest', 'owner'])->where('product_id', $project->id)
            ->when($access !== 'host', fn ($q) => $q->where(fn ($w) => $w->where('owner_facility_id', $facilityId)->orWhere(fn ($x) => $x->where('visibility', 'all')->whereNull('attachable_type'))))
            ->latest('updated_at')->get();
    }

    // ───────────────────────── Schedule ─────────────────────────

    public function assignPhase(ProjectPhase $phase, int $hostFacilityId, ?int $memberFacilityId): void
    {
        $project = Product::findOrFail($phase->product_id);
        $this->assertHost($project, $hostFacilityId);
        if ($memberFacilityId && !(($a = $this->access($project, $memberFacilityId)) instanceof ProjectMember)) {
            throw new \DomainException(__('الشركة ليست عضوا نشطا في المشروع'));
        }
        $phase->update(['assigned_facility_id' => $memberFacilityId]);
        $this->log($project, $hostFacilityId, 'phase', $phase->id, 'assigned', ['facility_id' => $memberFacilityId]);
    }

    /** Host: every phase + critical path; member: only the phases assigned to it (no dependencies on others' work exposed). */
    public function schedule(Product $project, string|ProjectMember $access, int $facilityId): array
    {
        $phases = ProjectPhase::with('translations')->where('product_id', $project->id)
            ->when($access !== 'host', fn ($q) => $q->where('assigned_facility_id', $facilityId))
            ->orderBy('sort')->orderBy('start_date')->get();
        $critical = [];
        if ($access === 'host' && $phases->isNotEmpty()) {
            $cpm = app(ContractClaimsService::class)->criticalPath($project);
            foreach ($cpm['rows'] ?? [] as $id => $row) {
                if (!empty($row['critical'])) {
                    $critical[] = (int) $id;
                }
            }
        }

        return ['phases' => $phases, 'critical' => $critical];
    }

    public function updatePhaseProgress(ProjectPhase $phase, int $facilityId, int $progress): void
    {
        $project = Product::findOrFail($phase->product_id);
        $access = $this->authorize($project, $facilityId, 'schedule');
        if ($access !== 'host' && (int) $phase->assigned_facility_id !== $facilityId) {
            abort(404);
        }
        $phase->update(['progress' => max(0, min(100, $progress))]);
        $this->log($project, $facilityId, 'phase', $phase->id, 'progress', ['progress' => $progress]);
    }

    // ───────────────────────── Site reports from members ─────────────────────────

    /**
     * A member's daily report: manpower by trade (no rates — the subcontractor's cost is its own business) and quantities
     * on its subcontract's BOQ line. It lands in the main contractor's site log as "submitted" for approval.
     */
    public function submitDailyReport(Product $project, int $facilityId, array $data): DailyReport
    {
        $access = $this->authorize($project, $facilityId, 'daily');
        if ($access === 'host') {
            throw new \DomainException(__('المقاول الرئيسي يكتب تقريره من صفحة الموقع'));
        }
        $date = \Carbon\Carbon::parse($data['report_date'])->toDateString();
        if (DailyReport::where('product_id', $project->id)->where('submitted_by_facility_id', $facilityId)->whereDate('report_date', $date)->exists()) {
            throw new \DomainException(__('قدمت تقرير هذا اليوم مسبقا'));
        }
        $subs = $this->memberSubcontracts($project, $facilityId);
        $boqIds = $subs->pluck('boq_item_id')->filter()->all();

        return DB::transaction(function () use ($project, $facilityId, $data, $date, $subs, $boqIds) {
            $report = DailyReport::create([
                'facility_id' => $project->facility_id, 'product_id' => $project->id, 'submitted_by_facility_id' => $facilityId, 'report_date' => $date,
                'weather' => $data['weather'] ?? null, 'work_hours' => $data['work_hours'] ?? null, 'work_stopped' => !empty($data['work_stopped']),
                'status' => 'submitted', 'submitted_by' => Auth::id(), 'created_by' => Auth::id(),
            ]);
            $report->translations()->create(['locale' => app()->getLocale(), 'work_done' => $data['work_done'] ?? null, 'obstacles' => $data['obstacles'] ?? null, 'notes' => $data['notes'] ?? null]);
            foreach ($data['labour'] ?? [] as $l) {
                if ((int) ($l['workers'] ?? 0) > 0) {
                    $report->labour()->create(['trade' => $l['trade'] ?? 'labourer', 'subcontract_id' => $subs->first()?->id, 'workers' => (int) $l['workers'],
                        'hours' => $l['hours'] ?? 8, 'daily_rate' => 0, 'cost' => 0]);
                }
            }
            foreach ($data['progress'] ?? [] as $p) {
                if (!empty($p['boq_item_id']) && (float) ($p['quantity'] ?? 0) > 0) {
                    if (!in_array((int) $p['boq_item_id'], array_map('intval', $boqIds), true)) {
                        throw new \DomainException(__('البند خارج نطاق عقد الباطن'));
                    }
                    $report->progress()->create(['boq_item_id' => $p['boq_item_id'], 'quantity' => $p['quantity']]);
                }
            }
            $this->log($project, $facilityId, 'daily_report', $report->id, 'submitted', ['date' => $date]);

            return $report;
        });
    }

    public function reportSafety(Product $project, int $facilityId, array $data): SafetyIncident
    {
        $this->authorize($project, $facilityId, 'safety');

        return DB::transaction(function () use ($project, $facilityId, $data) {
            $incident = SafetyIncident::create([
                'facility_id' => $project->facility_id, 'product_id' => $project->id, 'submitted_by_facility_id' => (int) $project->facility_id === $facilityId ? null : $facilityId,
                'number' => (int) SafetyIncident::where('facility_id', $project->facility_id)->lockForUpdate()->max('number') + 1,
                'occurred_at' => $data['occurred_at'], 'type' => $data['type'], 'severity' => $data['severity'] ?? 'low',
                'injured_count' => (int) ($data['injured_count'] ?? 0), 'lost_days' => (int) ($data['lost_days'] ?? 0), 'status' => 'open', 'reported_by' => Auth::id(),
            ]);
            $incident->translations()->create(['locale' => app()->getLocale(), 'title' => $data['title'], 'description' => $data['description'] ?? null]);
            $this->log($project, $facilityId, 'safety', $incident->id, 'reported', ['type' => $data['type'], 'severity' => $data['severity'] ?? 'low']);

            return $incident;
        });
    }

    // ───────────────────────── Main contractor dashboard ─────────────────────────

    public function dashboard(Product $project): array
    {
        $members = ProjectMember::with(['member', 'subcontract.translations'])->where('product_id', $project->id)->whereIn('status', ['invited', 'active'])->get();
        $today = today()->toDateString();
        $rows = $members->map(function (ProjectMember $m) use ($project, $today) {
            $fid = (int) $m->member_facility_id;
            $phases = ProjectPhase::where('product_id', $project->id)->where('assigned_facility_id', $fid)->get();
            $planned = $phases->sum(function ($p) {
                if (!$p->start_date || !$p->end_date) {
                    return 0;
                }
                $span = max(1, $p->start_date->diffInDays($p->end_date) + 1);
                $done = min($span, max(0, $p->start_date->diffInDays(today(), false) + 1));

                return $done / $span * 100 * ((float) ($p->weight ?: 1));
            });
            $weights = $phases->sum(fn ($p) => (float) ($p->weight ?: 1));

            return [
                'member' => $m,
                'open_rfis' => WorkspaceRfi::where('product_id', $project->id)->where('status', 'open')->where(fn ($q) => $q->where('from_facility_id', $fid)->orWhere('to_facility_id', $fid))->count(),
                'overdue_rfis' => WorkspaceRfi::where('product_id', $project->id)->where('status', 'open')->whereDate('due_date', '<', $today)->where(fn ($q) => $q->where('from_facility_id', $fid)->orWhere('to_facility_id', $fid))->count(),
                'pending_certificates' => PaymentCertificate::where('product_id', $project->id)->where('submitted_by_facility_id', $fid)->where('review_status', 'submitted')->count(),
                'reported_today' => DailyReport::where('product_id', $project->id)->where('submitted_by_facility_id', $fid)->whereDate('report_date', $today)->exists(),
                'open_incidents' => SafetyIncident::where('product_id', $project->id)->where('submitted_by_facility_id', $fid)->where('status', '!=', 'closed')->count(),
                'actual' => $weights > 0 ? round($phases->sum(fn ($p) => (float) $p->progress * (float) ($p->weight ?: 1)) / $weights, 1) : null,
                'planned' => $weights > 0 ? round($planned / $weights, 1) : null,
            ];
        });

        return [
            'rows' => $rows,
            'pending_variations' => VariationOrder::where('product_id', $project->id)->whereNotNull('subcontract_id')->where('acceptance_status', 'pending')->count(),
            'pending_subcontracts' => Subcontract::where('product_id', $project->id)->where('acceptance_status', 'pending')->count(),
            'documents_for_review' => WorkspaceDocumentRevision::whereIn('workspace_document_id', WorkspaceDocument::where('product_id', $project->id)->select('id'))->where('status', 'for_review')
                ->whereColumn('uploaded_by_facility_id', '!=', DB::raw((int) $project->facility_id))->count(),
            'reports_to_approve' => DailyReport::where('product_id', $project->id)->where('submitted_by_facility_id', '>', 0)->where('status', 'submitted')->count(),
            'unacknowledged' => WorkspaceCorrespondence::where('product_id', $project->id)->where('to_facility_id', $project->facility_id)->where('status', 'sent')->count(),
        ];
    }
}

<?php

namespace App\Support;

use App\Models\Approval;
use App\Models\ApprovalLimit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Amount-based approval limits with an escalation chain.
 *
 * The owner sets, per job role and document type, the most a member may approve alone
 * (approval_limits). No row = no limit, as before. When an action is above the member's
 * limit it is not done: it becomes an approval request. Anyone with a higher limit may
 * approve it; if their limit still doesn't cover the amount their approval is recorded as
 * a step and the request climbs on. Once someone whose limit covers it (or the owner)
 * approves, the stored action runs on its own and the requester is notified.
 */
class ApprovalChain
{
    /** document type => [Arabic label, permission needed to decide, stored action key]. */
    public const TYPES = [
        'purchase_order' => ['إرسال أمر شراء للمورد', 'procurement.edit'],
        'supplier_payment' => ['سداد مورد', 'payments.edit'],
        'variation_order' => ['اعتماد أمر تغيير', 'contracting.commercial.manage'],
        'subcontract_certificate' => ['اعتماد مستخلص مقاول باطن', 'contracting.commercial.manage'],
        'payroll' => ['اعتماد مسير الرواتب', 'payroll.edit'],
    ];

    /**
     * Actions that can be replayed once approved: key => [controller, method, [route param => model class]].
     * They are the same controller actions the member pressed, so every business rule still applies.
     */
    private const ACTIONS = [
        'voucher.settle' => [\App\Http\Controllers\Facility\AccountingControlsController::class, 'storeVoucher', []],
        'procurement.send' => [\App\Http\Controllers\Facility\FacilityProcurementController::class, 'send', ['purchaseOrder' => \App\Models\PurchaseOrder::class]],
        'procurement.pay' => [\App\Http\Controllers\Facility\FacilityProcurementController::class, 'pay', ['purchaseOrder' => \App\Models\PurchaseOrder::class]],
        'variations.decide' => [\App\Http\Controllers\Facility\FacilityContractingController::class, 'decideVariation', ['project' => \App\Models\Product::class, 'variation' => \App\Models\VariationOrder::class]],
        'certificates.approve' => [\App\Http\Controllers\Facility\FacilityContractingController::class, 'approveCertificate', ['project' => \App\Models\Product::class, 'certificate' => \App\Models\PaymentCertificate::class]],
        'payroll.status' => [\App\Http\Controllers\Facility\FacilityHrController::class, 'payrollStatus', ['run' => \App\Models\PayrollRun::class]],
    ];

    /** The approval being carried out right now (its action passes the gate). */
    private static ?Approval $executing = null;

    // ------------------------------------------------------------ limits

    /** The member's limit for a document type: null = no limit. */
    public static function limitFor(User $user, string $type): ?float
    {
        if (FacilityAccess::isOwnerLevel($user)) {
            return null;
        }
        $facility = FacilityAccess::facilityFor($user);
        if (!$facility) {
            return 0.0;
        }
        $roleIds = DB::table('user_facility_role')->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->where('user_facility_role.user_id', $user->id)->where('roles.facility_id', $facility->id)
            ->pluck('roles.id');
        if ($roleIds->isEmpty()) {
            return 0.0;
        }
        $limits = ApprovalLimit::where('facility_id', $facility->id)->where('document_type', $type)
            ->whereIn('role_id', $roleIds)->pluck('max_amount', 'role_id');
        // A role with no limit set for this document type is not limited
        if ($limits->count() < $roleIds->count()) {
            return null;
        }

        return (float) $limits->max();
    }

    public static function covers(?float $limit, float $amount): bool
    {
        return $limit === null || $amount <= $limit + 0.004;
    }

    // ------------------------------------------------------------ gate

    /**
     * Call at the start of a guarded action. Returns null when the member may go ahead;
     * otherwise a redirect telling them the request went up for approval.
     */
    public static function gate(string $type, float $amount, Model $subject, string $action, array $params, array $input = [], ?string $summary = null)
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }
        if (self::$executing && self::$executing->approvable_type === get_class($subject) && (int) self::$executing->approvable_id === (int) $subject->getKey() && self::$executing->type === $type) {
            return null;
        }
        $limit = self::limitFor($user, $type);
        if (self::covers($limit, $amount)) {
            return null;
        }

        $approval = self::request($user, $type, $amount, $subject, $action, $params, $input, $summary, $limit);

        return back()->with('success', __('المبلغ') . ' ' . number_format($amount, 2) . ' ' . __('أعلى من حد اعتمادك') . ' (' . number_format((float) $limit, 2) . '). '
            . __('أرسل طلب موافقة رقم') . ' ' . $approval->id . ' ' . __('وسينفذ تلقائيا عند اعتماده.'));
    }

    private static function request(User $user, string $type, float $amount, Model $subject, string $action, array $params, array $input, ?string $summary, ?float $limit): Approval
    {
        $facilityId = (int) ($subject->getAttribute('facility_id') ?: FacilityAccess::facilityFor($user)?->id);
        $existing = Approval::where('approvable_type', get_class($subject))->where('approvable_id', $subject->getKey())
            ->where('type', $type)->where('status', 'pending')->first();
        $payload = ['action' => $action, 'params' => $params, 'input' => $input, 'summary' => $summary, 'requester_limit' => $limit];

        if ($existing) {
            $existing->update(['amount' => $amount, 'payload' => $payload, 'requested_by' => $user->id]);
            $approval = $existing;
        } else {
            $approval = Approval::create([
                'facility_id' => $facilityId,
                'approvable_type' => get_class($subject),
                'approvable_id' => $subject->getKey(),
                'requested_by' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'status' => 'pending',
                'payload' => $payload,
                'steps' => [],
            ]);
        }
        AuditTrail::event($facilityId, $subject, null, 'approval_requested', null, ['document_type' => __(self::TYPES[$type][0]), 'amount' => $amount, 'requested_by' => $user->name]);
        self::notifyDeciders($approval);

        return $approval;
    }

    // ------------------------------------------------------------ deciding

    /** The highest limit already in the chain (requester or an earlier approver). */
    private static function reached(Approval $approval): float
    {
        $levels = [(float) ($approval->payload['requester_limit'] ?? 0)];
        foreach ($approval->steps ?? [] as $s) {
            $levels[] = (float) ($s['limit'] ?? 0);
        }

        return max($levels);
    }

    public static function canDecide(User $user, Approval $approval): bool
    {
        if ($approval->status !== 'pending' || !isset(self::TYPES[$approval->type])) {
            return false;
        }
        $facility = FacilityAccess::facilityFor($user);
        if (!$facility || (int) $approval->facility_id !== (int) $facility->id) {
            return false;
        }
        if (FacilityAccess::isOwnerLevel($user)) {
            return true;
        }
        // Separation of duties: nobody approves their own request or approves twice
        if ((int) $approval->requested_by === (int) $user->id || collect($approval->steps ?? [])->contains('user_id', $user->id)) {
            return false;
        }
        if (!FacilityAccess::can($user, [self::TYPES[$approval->type][1], 'contracting.approvals.decide'])) {
            return false;
        }
        $limit = self::limitFor($user, $approval->type);

        // Only someone above everyone already in the chain moves it forward
        return $limit === null || $limit > self::reached($approval);
    }

    /** @return array{0: bool, 1: string} [ok, message] */
    public static function decide(User $user, Approval $approval, string $decision, ?string $notes = null): array
    {
        if (!self::canDecide($user, $approval)) {
            return [false, __('لا يمكنك البت في هذا الطلب: حد اعتمادك لا يكفي أو أنت مقدم الطلب.')];
        }
        $facilityId = (int) $approval->facility_id;
        $subject = $approval->approvable;

        if ($decision === 'rejected') {
            $approval->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'notes' => $notes ?: $approval->notes]);
            AuditTrail::event($facilityId, $subject ?? $approval, $approval->approvable_id, 'rejected', null, ['document_type' => __(self::TYPES[$approval->type][0]), 'amount' => (float) $approval->amount, 'notes' => $notes]);
            self::notify([$approval->requested_by], $approval, __('انرفض طلب الموافقة') . ': ' . __(self::TYPES[$approval->type][0]) . ' — ' . number_format((float) $approval->amount, 2) . ($notes ? ' (' . $notes . ')' : ''));

            return [true, __('تم رفض الطلب')];
        }

        $limit = self::limitFor($user, $approval->type);
        if (!self::covers($limit, (float) $approval->amount)) {
            // A step up the chain: recorded, and the request climbs to the next level
            $steps = $approval->steps ?? [];
            $steps[] = ['user_id' => $user->id, 'name' => $user->name, 'limit' => $limit, 'at' => now()->toDateTimeString(), 'notes' => $notes];
            $approval->update(['steps' => $steps]);
            AuditTrail::event($facilityId, $subject ?? $approval, $approval->approvable_id, 'approval_step', null, ['document_type' => __(self::TYPES[$approval->type][0]), 'amount' => (float) $approval->amount, 'decided_by' => $user->name]);
            self::notifyDeciders($approval->fresh());

            return [true, __('سجلنا موافقتك، والطلب انتقل للمستوى الأعلى لأن المبلغ فوق حدك.')];
        }

        // Final approval: carry out the stored action
        if (!$subject) {
            return [false, __('المستند المرتبط بالطلب غير موجود')];
        }
        [$ok, $message] = self::execute($approval);
        if (!$ok) {
            return [false, __('ما قدرنا ننفذ الإجراء بعد الاعتماد') . ': ' . $message];
        }
        $approval->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now(), 'notes' => $notes ?: $approval->notes]);
        AuditTrail::event($facilityId, $subject, null, 'approved', null, ['document_type' => __(self::TYPES[$approval->type][0]), 'amount' => (float) $approval->amount, 'decided_by' => $user->name]);
        self::notify([$approval->requested_by], $approval, __('انعتمد طلبك وتنفذ') . ': ' . __(self::TYPES[$approval->type][0]) . ' — ' . number_format((float) $approval->amount, 2));

        return [true, __('تم الاعتماد وتنفيذ الإجراء')];
    }

    /** Replay the stored controller action (same validation and business rules). */
    private static function execute(Approval $approval): array
    {
        $payload = $approval->payload ?? [];
        $def = self::ACTIONS[$payload['action'] ?? ''] ?? null;
        if (!$def) {
            return [false, __('إجراء غير معروف')];
        }
        [$controller, $method, $bindings] = $def;
        $args = [];
        foreach ($bindings as $param => $class) {
            $model = $class::find($payload['params'][$param] ?? null);
            if (!$model || ((int) ($model->getAttribute('facility_id') ?? $approval->facility_id) !== (int) $approval->facility_id)) {
                return [false, __('المستند المرتبط بالطلب غير موجود')];
            }
            $args[$param] = $model;
        }
        $request = Request::create('/', 'POST', $payload['input'] ?? []);
        $request->setUserResolver(fn () => Auth::user());
        $request->setLaravelSession(session()->driver());
        $args['request'] = $request;

        $errorsBefore = session()->get('errors');
        self::$executing = $approval;
        try {
            DB::beginTransaction();
            app()->call([app($controller), $method], $args);
            $errors = session()->get('errors');
            if ($errors && $errors !== $errorsBefore) {
                DB::rollBack();
                session()->forget('errors');

                return [false, collect($errors->all())->first() ?? __('خطأ')];
            }
            DB::commit();

            return [true, ''];
        } catch (ValidationException $e) {
            DB::rollBack();

            return [false, collect($e->errors())->flatten()->first() ?? $e->getMessage()];
        } catch (HttpExceptionInterface $e) {
            DB::rollBack();

            return [false, $e->getMessage() ?: __('الإجراء غير متاح بحالة المستند الحالية')];
        } catch (\DomainException $e) {
            DB::rollBack();

            return [false, $e->getMessage()];
        } finally {
            self::$executing = null;
        }
    }

    /** Where the document of a request can be opened. */
    public static function link(Approval $approval): ?string
    {
        $s = $approval->approvable;
        if (!$s) {
            return null;
        }

        return match (true) {
            $s instanceof \App\Models\Invoice => route('facility.invoices.show', $s),
            $s instanceof \App\Models\PurchaseOrder => route('facility.procurement.show', $s),
            $s instanceof \App\Models\VariationOrder => route('facility.projects.commercial', [$s->product_id, 'tab' => 'variations']),
            $s instanceof \App\Models\PaymentCertificate => route('facility.projects.commercial', [$s->product_id, 'tab' => $s->party === 'client' ? 'certificates' : 'subcontracts']),
            $s instanceof \App\Models\PayrollRun => route('facility.hr.payroll.show', $s),
            default => null,
        };
    }

    /** Who still has to approve: the chain so far, in words. */
    public static function stepsText(Approval $approval): string
    {
        return collect($approval->steps ?? [])->map(fn ($s) => ($s['name'] ?? '') . ' ✓')->implode(' ← ');
    }

    // ------------------------------------------------------------ notifications

    private static function notifyDeciders(Approval $approval): void
    {
        $facility = \App\Models\Facility::find($approval->facility_id);
        if (!$facility) {
            return;
        }
        $candidates = $facility->users()->get();
        if ($facility->owner_user_id) {
            $candidates->push(User::find($facility->owner_user_id));
        }
        $ids = $candidates->filter()->unique('id')->filter(fn ($u) => self::canDecide($u, $approval))->pluck('id')->all();
        FacilityAccess::flush();
        self::notify($ids, $approval, __('طلب موافقة بانتظارك') . ': ' . __(self::TYPES[$approval->type][0]) . ' — ' . number_format((float) $approval->amount, 2)
            . ($approval->payload['summary'] ?? null ? ' (' . $approval->payload['summary'] . ')' : ''));
    }

    private static function notify(array $userIds, Approval $approval, string $message): void
    {
        $url = route('facility.approval-requests.index', [], false);
        foreach (array_unique(array_filter($userIds)) as $id) {
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => 'approval.request',
                'notifiable_type' => User::class,
                'notifiable_id' => $id,
                'data' => json_encode(['message' => $message, 'url' => $url, 'approval_id' => $approval->id], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}

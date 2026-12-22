<?php

namespace App\Services;

use App\Models\SampleOrder;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a sample, one step at a time: every move is checked against where the sample is
 * and who is allowed to make it, and leaves a line in the sample's timeline.
 */
class SampleOrderService
{
    /** action => [allowed from-statuses, to-status (null = decided by the sample), permission, label, note required] */
    public const ACTIONS = [
        'submit' => [['draft'], null, 'samples.edit', 'إرسال الطلب', false],
        'finance_approve' => [['pending_finance'], 'sent_to_factory', 'samples.finance', 'اعتماد التكلفة', false],
        'finance_reject' => [['pending_finance'], 'rejected', 'samples.finance', 'رفض التكلفة', true],
        'start' => [['sent_to_factory', 'rework'], 'in_progress', 'samples.factory', 'بدء التصنيع', false],
        'ready' => [['in_progress'], 'ready', 'samples.factory', 'العينة جاهزة', false],
        'handover' => [['ready'], 'handed_to_sales', 'samples.factory', 'تسليم للمبيعات', false],
        'present' => [['handed_to_sales'], 'presented', 'samples.edit', 'عرض على العميل', false],
        'customer_approve' => [['presented'], 'approved', 'samples.edit', 'اعتمد العميل', false],
        'customer_reject' => [['presented'], 'rejected', 'samples.edit', 'رفض العميل', true],
        'customer_changes' => [['presented'], 'needs_change', 'samples.edit', 'طلب العميل تعديلا', true],
        'rework' => [['needs_change'], 'rework', 'samples.edit', 'إعادة تصنيع', false],
        'close' => [['approved', 'rejected'], 'closed', 'samples.edit', 'إغلاق', false],
    ];

    public static function label(string $action): string
    {
        return __(self::ACTIONS[$action][3] ?? $action);
    }

    /** Actions this person could press on this sample right now. */
    public function available(SampleOrder $sample, ?User $user): array
    {
        return collect(self::ACTIONS)
            ->filter(fn ($a) => in_array($sample->status, $a[0], true) && FacilityAccess::can($user, $a[2]))
            ->keys()->all();
    }

    public function transition(SampleOrder $sample, string $action, User $user, ?string $note = null): SampleOrder
    {
        if (!isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['action' => __('إجراء غير معروف')]);
        }
        [$from, $to, $permission, , $noteRequired] = self::ACTIONS[$action];

        return DB::transaction(function () use ($sample, $action, $user, $note, $from, $to, $permission, $noteRequired) {
            $locked = SampleOrder::whereKey($sample->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, $permission)) {
                throw ValidationException::withMessages(['action' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['action' => __('لا يمكن تنفيذ هذا الإجراء والعينة في حالتها الحالية')]);
            }
            if ($noteRequired && blank($note)) {
                throw ValidationException::withMessages(['note' => __('اكتب السبب')]);
            }

            $before = $locked->status;
            $to ??= $locked->needsFinance() ? 'pending_finance' : 'sent_to_factory';
            // a cost added while the client asked for changes was never approved: finance sees it before the rework
            if ($action === 'rework' && $locked->needsFinance() && !$locked->invoice_id) {
                $to = 'pending_finance';
            }
            $locked->update(['status' => $to, 'closed_at' => $to === 'closed' ? now() : $locked->closed_at]);
            $locked->events()->create(['action' => $action, 'from_status' => $before, 'to_status' => $to, 'user_id' => $user->id, 'note' => $note]);

            // tell the people whose turn it is now
            if ($to === 'pending_finance') {
                $this->notifyHolders($locked, 'samples.finance', __('عينة بانتظار اعتماد التكلفة'), $user);
            } elseif ($to === 'sent_to_factory') {
                $this->notifyHolders($locked, 'samples.factory', __('عينة جديدة للتصنيع'), $user);
            }

            // a paid sample is invoiced to the client the moment its cost is approved
            if ($action === 'finance_approve' && $locked->needsFinance() && !$locked->invoice_id) {
                $this->invoiceSample($locked, $user);
            }

            return $locked;
        });
    }

    /**
     * In-app notification (also picked up by device push) to every active member of the sample's company who holds
     * $permission there — never anyone of another company, and not the person who made the move.
     */
    private function notifyHolders(SampleOrder $sample, string $permission, string $label, User $actor): void
    {
        $facility = \App\Models\Facility::find($sample->facility_id);
        if (!$facility) {
            return;
        }
        $users = $facility->users()->where('is_active', true)->get()->keyBy('id');
        if ($facility->owner_user_id && !$users->has($facility->owner_user_id)) {
            $owner = User::where('is_active', true)->find($facility->owner_user_id);
            $owner && $users->put($owner->id, $owner);
        }
        $message = $label . ' · ' . $sample->number . ' · ' . $sample->title;
        $url = route('facility.samples.show', $sample, false);
        foreach ($users as $u) {
            if ((int) $u->id === (int) $actor->id
                || (int) FacilityAccess::facilityFor($u)?->id !== (int) $facility->id
                || !FacilityAccess::can($u, $permission)) {
                continue;
            }
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'sample.' . $permission,
                'notifiable_type' => $u->getMorphClass(), 'notifiable_id' => $u->id,
                'data' => json_encode(['message' => $message, 'url' => $url, 'urgent' => false], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Issue a real sales invoice (with the company's standard VAT) for the sample's approved cost. */
    private function invoiceSample(SampleOrder $sample, User $user): \App\Models\Invoice
    {
        $rate = \App\Services\TaxService::standardRate((int) $sample->facility_id);
        $net = round((float) $sample->cost, 2);
        $vat = round($net * $rate / 100, 2);

        $invoice = \App\Models\Invoice::create([
            'facility_id' => $sample->facility_id,
            'contract_id' => null,
            'invoice_type' => 'sale',
            'invoice_kind' => 'simplified',
            'buyer_name' => $sample->client_name,
            'amount' => $net,
            'tax_category' => 'standard',
            'tax_rate' => $rate / 100,
            'tax_amount' => $vat,
            'net_amount' => round($net + $vat, 2),
            'due_date' => today(),
            'status' => 'sent',
            'paid_amount' => 0,
            'remaining_amount' => round($net + $vat, 2),
            'notes' => __('فاتورة عينة') . ' ' . $sample->number . ' — ' . $sample->title,
            'created_by' => $user->id,
        ]);
        $invoice->createAccountingEntries();
        $sample->update(['invoice_id' => $invoice->id]);

        return $invoice;
    }
}

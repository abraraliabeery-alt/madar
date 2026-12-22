<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A delivery note's life, and the rule that a work-order line is never delivered beyond what was produced. */
class DeliveryNoteService
{
    /** action => [from-statuses, to-status, permission, label, note required] */
    public const ACTIONS = [
        'dispatch' => [['draft'], 'dispatched', 'deliveries.manage', 'إرسال للتوصيل', false],
        'deliver' => [['dispatched'], 'delivered', 'deliveries.manage', 'تأكيد التسليم للعميل', false],
        // a dispatched note can still be cancelled (goods came back) until the client signs for it
        'cancel' => [['draft', 'dispatched'], 'cancelled', 'deliveries.manage', 'إلغاء إذن التسليم', true],
    ];

    public static function label(string $action): string
    {
        return __(self::ACTIONS[$action][3] ?? $action);
    }

    public function available(DeliveryNote $note, ?User $user): array
    {
        return collect(self::ACTIONS)
            ->filter(fn ($a) => in_array($note->status, $a[0], true) && FacilityAccess::can($user, $a[2]))
            ->keys()->all();
    }

    /** Check delivery lines against what the linked work-order items still have to deliver. */
    public function checkItems(array $items, int $facilityId, ?int $workOrderId = null): void
    {
        foreach ($items as $i => $item) {
            if (empty($item['work_order_item_id'])) {
                continue;
            }
            $line = \App\Models\WorkOrderItem::with('workOrder')->find($item['work_order_item_id']);
            // a line must belong to this company and, when the note names a work order, to that order
            if (!$line || (int) $line->workOrder?->facility_id !== $facilityId
                || ($workOrderId !== null && (int) $line->work_order_id !== $workOrderId)) {
                throw ValidationException::withMessages(["items.$i" => __('بند التسليم غير موجود')]);
            }
            $left = max(0, (float) $line->produced_qty - (float) $line->delivered_qty);
            if ((float) $item['quantity'] > $left + 0.0005) {
                throw ValidationException::withMessages(["items.$i" => __('الكمية أكبر من الجاهز للتسليم في هذا البند') . ' (' . rtrim(rtrim(number_format($left, 3, '.', ''), '0'), '.') . ')']);
            }
        }
    }

    public function transition(DeliveryNote $note, string $action, User $user, ?string $receivedBy = null, ?string $noteText = null): DeliveryNote
    {
        if (!isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['action' => __('إجراء غير معروف')]);
        }
        [$from, $to, $permission, , $noteRequired] = self::ACTIONS[$action];

        return DB::transaction(function () use ($note, $action, $user, $receivedBy, $noteText, $from, $to, $permission, $noteRequired) {
            $locked = DeliveryNote::whereKey($note->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, $permission)) {
                throw ValidationException::withMessages(['action' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['action' => __('لا يمكن تنفيذ هذا الإجراء وإذن التسليم في حالته الحالية')]);
            }
            if ($noteRequired && blank($noteText)) {
                throw ValidationException::withMessages(['note' => __('اكتب السبب')]);
            }
            if ($action === 'dispatch' && !$locked->items()->exists()) {
                throw ValidationException::withMessages(['action' => __('أضف بندا واحدا على الأقل قبل الإرسال')]);
            }
            if ($action === 'deliver' && blank($receivedBy)) {
                throw ValidationException::withMessages(['received_by' => __('اسم المستلم مطلوب')]);
            }

            $before = $locked->status;
            if ($action === 'dispatch') {
                // the goods left the factory: mark them delivered on the work-order lines
                foreach ($locked->items()->whereNotNull('work_order_item_id')->lockForUpdate()->get() as $item) {
                    $line = $item->workOrderItem()->lockForUpdate()->firstOrFail();
                    $left = (float) $line->produced_qty - (float) $line->delivered_qty;
                    if ((float) $item->quantity > $left + 0.0005) {
                        throw ValidationException::withMessages(['action' => __('الكمية أكبر من الجاهز للتسليم في هذا البند') . ' (' . $line->description . ')']);
                    }
                    $line->update(['delivered_qty' => round((float) $line->delivered_qty + (float) $item->quantity, 3)]);
                }
            }
            if ($action === 'cancel' && $before === 'dispatched') {
                // the goods are back at the factory: they can be delivered again
                foreach ($locked->items()->whereNotNull('work_order_item_id')->get() as $item) {
                    $line = $item->workOrderItem()->lockForUpdate()->first();
                    if ($line) {
                        $line->update(['delivered_qty' => max(0, round((float) $line->delivered_qty - (float) $item->quantity, 3))]);
                    }
                }
            }
            $locked->update([
                'status' => $to,
                'received_by' => $action === 'deliver' ? $receivedBy : $locked->received_by,
                'delivered_at' => $action === 'deliver' ? now() : $locked->delivered_at,
            ]);
            $locked->events()->create(['action' => $action, 'from_status' => $before, 'to_status' => $to, 'user_id' => $user->id, 'note' => $noteText]);

            return $locked;
        });
    }
}

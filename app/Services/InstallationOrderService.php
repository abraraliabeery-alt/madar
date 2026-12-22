<?php

namespace App\Services;

use App\Models\InstallationOrder;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The life of an installation order at the client's site. */
class InstallationOrderService
{
    /** action => [from-statuses, to-status, permission, label, note required] */
    public const ACTIONS = [
        'schedule' => [['draft'], 'scheduled', 'install.manage', 'جدولة التركيب', false],
        'start' => [['scheduled'], 'in_progress', 'install.manage', 'بدء التركيب', false],
        'finish' => [['in_progress'], 'installed', 'install.manage', 'انتهاء التركيب', false],
        'accept' => [['installed'], 'accepted', 'install.manage', 'استلام العميل', false],
        'cancel' => [['draft', 'scheduled'], 'cancelled', 'install.manage', 'إلغاء أمر التركيب', true],
    ];

    public static function label(string $action): string
    {
        return __(self::ACTIONS[$action][3] ?? $action);
    }

    public function available(InstallationOrder $order, ?User $user): array
    {
        return collect(self::ACTIONS)
            ->filter(fn ($a) => in_array($order->status, $a[0], true) && FacilityAccess::can($user, $a[2]))
            ->keys()->all();
    }

    public function transition(InstallationOrder $order, string $action, User $user, ?string $note = null): InstallationOrder
    {
        if (!isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['action' => __('إجراء غير معروف')]);
        }
        [$from, $to, $permission, , $noteRequired] = self::ACTIONS[$action];

        return DB::transaction(function () use ($order, $action, $user, $note, $from, $to, $permission, $noteRequired) {
            $locked = InstallationOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, $permission)) {
                throw ValidationException::withMessages(['action' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['action' => __('لا يمكن تنفيذ هذا الإجراء وأمر التركيب في حالته الحالية')]);
            }
            if ($noteRequired && blank($note)) {
                throw ValidationException::withMessages(['note' => __('اكتب السبب')]);
            }
            if ($action === 'schedule' && !$locked->scheduled_date) {
                throw ValidationException::withMessages(['scheduled_date' => __('حدد تاريخ التركيب أولا')]);
            }

            $before = $locked->status;
            $locked->update(['status' => $to]);
            $locked->events()->create(['action' => $action, 'from_status' => $before, 'to_status' => $to, 'user_id' => $user->id, 'note' => $note]);

            // client acceptance closes the linked production order too
            if ($action === 'accept' && $locked->work_order_id) {
                $wo = $locked->workOrder()->lockForUpdate()->first();
                if ($wo && $wo->status === 'completed') {
                    $wo->update(['status' => 'delivered']);
                    $wo->events()->create(['action' => 'deliver', 'from_status' => 'completed', 'to_status' => 'delivered', 'user_id' => $user->id, 'note' => __('استلام العميل بعد التركيب') . ' ' . $locked->number]);
                }
            }

            return $locked;
        });
    }
}

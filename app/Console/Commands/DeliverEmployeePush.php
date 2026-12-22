<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\EmployeeWebPush;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

class DeliverEmployeePush extends Command
{
    protected $signature = 'notifications:deliver-devices';
    protected $description = 'Deliver new unread employee notifications to subscribed devices';

    public function handle(EmployeeWebPush $push): int
    {
        if (!$push->publicKey()) {
            return self::SUCCESS;
        }
        DB::table('employee_push_devices')->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
            ->chunkById(100, function ($devices) use ($push) {
                foreach ($devices as $device) {
                    $seen = json_decode($device->cursor_ids, true, 512, JSON_THROW_ON_ERROR);
                    $user = User::find($device->user_id);
                    if (!$user || !$user->is_active) {
                        continue;
                    }
                    $rows = $user->unreadNotifications()->reorder()->where(fn ($q) => $q
                        ->where('created_at', '>', $device->cursor_at)
                        ->orWhere(fn ($q) => $q->where('created_at', $device->cursor_at)->whereNotIn('id', $seen)))
                        ->orderBy('created_at')->orderBy('id')->limit(100)->get(['id', 'created_at']);
                    if ($rows->isEmpty()) {
                        continue;
                    }
                    $target = DB::table('employee_push_devices')->where('id', $device->id)->where('user_id', $user->id);
                    try {
                        $response = $push->send($device->endpoint);
                        if (in_array($response->status(), [404, 410], true)) {
                            $target->delete();
                            continue;
                        }
                        if ($response->successful()) {
                            $stamp = $rows->last()->created_at->toDateTimeString();
                            $ids = $rows->filter(fn ($row) => $row->created_at->toDateTimeString() === $stamp)->pluck('id')->all();
                            if ($stamp === $device->cursor_at) {
                                $ids = array_merge($seen, $ids);
                            }
                            $target->update(['cursor_at' => $stamp, 'cursor_ids' => json_encode($ids), 'retry_at' => null]);
                            continue;
                        }
                    } catch (ConnectionException) {
                        // Keep the cursor so the next delivery attempt includes these notifications.
                    }
                    $target->update(['retry_at' => now()->addMinutes(5)]);
                }
            });
        return self::SUCCESS;
    }
}

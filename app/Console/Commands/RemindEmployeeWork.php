<?php

namespace App\Console\Commands;

use App\Models\Approval;
use App\Models\Facility;
use App\Models\Task;
use App\Models\User;
use App\Support\ApprovalChain;
use App\Support\FacilityAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class RemindEmployeeWork extends Command
{
    protected $signature = 'reminders:employee-work';
    protected $description = 'Remind employees about due work and escalate overdue assignments';

    public function handle(): int
    {
        $local = now('Asia/Riyadh');
        if ($local->hour < 8 || $local->hour >= 18) {
            return self::SUCCESS;
        }
        $today = $local->toDateString();
        $tomorrow = $local->copy()->addDay()->toDateString();
        Task::whereIn('status', ['open', 'assigned', 'in_progress'])
            ->where('deadline', '<', $local->copy()->addDays(2)->startOfDay()->toDateString())
            ->chunkById(100, function ($tasks) use ($today, $tomorrow) {
                foreach ($tasks as $candidate) {
                    DB::transaction(function () use ($candidate, $today, $tomorrow) {
                        $task = Task::lockForUpdate()->find($candidate->id);
                        if (!$task?->deadline || !in_array($task->status, ['open', 'assigned', 'in_progress'], true)) {
                            return;
                        }
                        $due = $task->deadline->toDateString();
                        if ($due > $tomorrow) {
                            return;
                        }
                        $facility = $task->product_id ? $task->project?->facility : $task->createdBy?->facilities()->first();
                        if (!$facility) {
                            return;
                        }
                        $overdue = $due < $today;
                        $recipients = $task->users()->where('is_active', true)->get()->keyBy('id');
                        if ($overdue && $task->createdBy?->is_active) {
                            $recipients->put($task->created_by, $task->createdBy);
                        }
                        $name = $task->getTranslatedName() ?: '#'.$task->id;
                        $label = $overdue ? 'مهمة متأخرة' : ($due === $today ? 'مهمة تستحق اليوم' : 'مهمة تستحق غدا');
                        foreach ($recipients as $user) {
                            if ((int) FacilityAccess::facilityFor($user)?->id !== (int) $facility->id
                                || !FacilityAccess::allows($user, 'facility.tasks.show', 'GET')
                                || ($task->product_id && !FacilityAccess::canSeeProject($user, $task->product_id))) {
                                continue;
                            }
                            $message = $overdue && $user->id == $task->created_by ? 'متابعة مهمة متأخرة' : $label;
                            $this->remind($user, 'task.deadline', $task->id, $today, $message.' · '.$name.' · '.$due,
                                route('facility.tasks.show', $task, false), $overdue || $task->priority === 'high');
                        }
                    });
                }
                FacilityAccess::flush();
            });

        Approval::pending()->where('updated_at', '<=', now()->subDay())->chunkById(100, function ($approvals) use ($today) {
            foreach ($approvals as $candidate) {
                DB::transaction(function () use ($candidate, $today) {
                    $approval = Approval::pending()->where('updated_at', '<=', now()->subDay())->lockForUpdate()->find($candidate->id);
                    if (!$approval || !($facility = Facility::find($approval->facility_id))) {
                        return;
                    }
                    $users = $facility->users()->where('is_active', true)->get()->keyBy('id');
                    if ($facility->owner_user_id && !$users->has($facility->owner_user_id)) {
                        $owner = User::where('is_active', true)->find($facility->owner_user_id);
                        if ($owner) {
                            $users->put($owner->id, $owner);
                        }
                    }
                    foreach ($users as $user) {
                        if (ApprovalChain::canDecide($user, $approval)) {
                            $this->remind($user, 'approval.waiting', $approval->id, $today,
                                'بانتظار قرارك · '.ApprovalChain::TYPES[$approval->type][0].' #'.$approval->id,
                                route('facility.approval-requests.index', [], false), true);
                        }
                    }
                });
            }
            FacilityAccess::flush();
        });
        return self::SUCCESS;
    }

    private function remind(User $user, string $type, int $record, string $day, string $message, string $url, bool $urgent): void
    {
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "madar/employee-reminders/$type/$record/$day/$user->id")->toString();
        DB::table('notifications')->insertOrIgnore([
            'id' => $id, 'type' => $type, 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => json_encode(compact('message', 'url', 'urgent'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

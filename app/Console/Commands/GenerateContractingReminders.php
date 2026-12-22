<?php

namespace App\Console\Commands;

use App\Models\Facility;
use App\Notifications\GenericNotification;
use App\Services\FinancialStatsService;
use Illuminate\Console\Command;

/**
 * Daily heads-up for contracting companies, so the owner does not have to go
 * looking: overdue client invoices, invoices falling due in the next 3 days,
 * and overdue tasks. Each item is notified once while it stays unread.
 */
class GenerateContractingReminders extends Command
{
    protected $signature = 'reminders:contracting';
    protected $description = 'إشعارات يومية لشركات المقاولات: فواتير متأخرة، فواتير يقرب استحقاقها، ومهام متأخرة';

    public function handle(): int
    {
        $facilities = Facility::with('facilityCategory')
            ->whereHas('facilityCategory', fn ($q) => $q->whereIn('platform_mode', ['contracting', 'lifecycle']))
            ->get();

        $sent = 0;
        $today = now()->startOfDay();

        foreach ($facilities as $facility) {
            $users = $facility->users;
            if ($users->isEmpty()) {
                continue;
            }

            $open = fn () => FinancialStatsService::arInvoices($facility)
                ->where('remaining_amount', '>', 0)
                ->whereNotIn('status', ['paid', 'cancelled', 'draft']);

            foreach ($open()->whereDate('due_date', '<', $today)->get() as $invoice) {
                $sent += $this->notifyOnce($users, 'invoice_overdue', $invoice->id,
                    __('فاتورة متأخرة') . ' ' . $invoice->invoice_number . ' — ' . number_format((float) $invoice->remaining_amount, 0) . ' ' . __('ر.س')
                    . ' · ' . __('كانت مستحقة') . ' ' . optional($invoice->due_date)->format('Y-m-d'));
            }

            foreach ($open()->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(3)->toDateString()])->get() as $invoice) {
                $sent += $this->notifyOnce($users, 'invoice_due_soon', $invoice->id,
                    __('فاتورة يقرب استحقاقها') . ' ' . $invoice->invoice_number . ' — ' . number_format((float) $invoice->remaining_amount, 0) . ' ' . __('ر.س')
                    . ' · ' . optional($invoice->due_date)->format('Y-m-d'));
            }

            // Iqama / work permit / passport expiring within 30 days (or already expired)
            $docNames = ['id' => __('الإقامة'), 'work_permit' => __('رخصة العمل'), 'passport' => __('الجواز')];
            $docRef = ['id' => 1, 'work_permit' => 2, 'passport' => 3];
            foreach (\App\Models\Employee::where('facility_id', $facility->id)->active()->with('translations')->get() as $employee) {
                foreach ($employee->expiringDocuments(30) as $doc) {
                    $sent += $this->notifyOnce($users, 'document_expiring', $employee->id * 10 + $docRef[$doc['key']],
                        ($docNames[$doc['key']] ?? '') . ' ' . $employee->name . ' — '
                        . ($doc['days'] == 0 ? __('تنتهي اليوم') : ($doc['days'] < 0 ? __('منتهية منذ') . ' ' . abs($doc['days']) . ' ' . __('يوم') : __('تنتهي بعد') . ' ' . $doc['days'] . ' ' . __('يوم')))
                        . ' (' . $doc['date']->format('Y-m-d') . ')');
                }
            }

            // Bank guarantees: a heads-up at 30, 14 and 7 days before expiry, and once expired while still not released
            $types = \App\Models\BankGuarantee::typeLabels();
            foreach (\App\Models\BankGuarantee::where('facility_id', $facility->id)->expiringWithin(30)->with('translations')->get() as $g) {
                $days = (int) today()->diffInDays($g->expiry_date, false);
                $bucket = $days < 0 ? 4 : ($days <= 7 ? 3 : ($days <= 14 ? 2 : 1));
                $what = ($types[$g->type] ?? '') . ($g->guarantee_number ? ' ' . $g->guarantee_number : '') . ' — ' . $g->tr('bank_name')
                    . ' — ' . number_format((float) $g->amount, 0) . ' ' . __('ر.س');
                $sent += $this->notifyOnce($users, 'guarantee_expiring', $g->id * 10 + $bucket,
                    ($days < 0 ? __('ضمان بنكي منتهي ولم يفرج عنه') : __('ضمان بنكي ينتهي بعد') . ' ' . $days . ' ' . __('يوم'))
                    . ': ' . $what . ' (' . $g->expiry_date->format('Y-m-d') . ')');
            }

            $tasks = $facility->tasks()
                ->whereIn('status', ['open', 'assigned', 'in_progress'])
                ->whereNotNull('deadline')
                ->where('deadline', '<', now())
                ->with(['translations', 'users'])
                ->get();

            foreach ($tasks as $task) {
                // Notify the assignees when there are any, otherwise the whole team
                $targets = $task->users->isNotEmpty() ? $task->users : $users;
                $sent += $this->notifyOnce($targets, 'task_overdue', $task->id,
                    __('مهمة متأخرة') . ': ' . ($task->getTranslatedName() ?: ($task->type ?: '#' . $task->id))
                    . ' · ' . $task->deadline->format('Y-m-d'));
            }
        }

        $this->info("Sent {$sent} notifications.");

        return self::SUCCESS;
    }

    protected function notifyOnce($users, string $type, int $refId, string $message): int
    {
        $sent = 0;
        foreach ($users as $user) {
            $exists = $user->notifications()
                ->whereNull('read_at')
                ->where('data->type', $type)
                ->where('data->ref_id', $refId)
                ->exists();

            if (!$exists) {
                $user->notify(new GenericNotification($type, $message, ['ref_id' => $refId]));
                $sent++;
            }
        }

        return $sent;
    }
}

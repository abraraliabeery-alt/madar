<?php

namespace App\Console\Commands;

use App\Jobs\DeliverWebhook;
use App\Models\Integration\ApiIdempotencyKey;
use App\Models\Integration\ApiRequestLog;
use App\Models\Integration\WebhookDelivery;
use Illuminate\Console\Command;

/**
 * Integration housekeeping: re-queue webhook deliveries whose retry time has passed
 * (covers lost jobs and the sync queue driver) and prune old request logs / idempotency keys.
 */
class IntegrationMaintenance extends Command
{
    protected $signature = 'integration:maintenance {--retry-only : Only re-queue due webhook deliveries}';

    protected $description = 'Re-queue due webhook deliveries and prune integration API logs';

    public function handle(): int
    {
        $requeued = 0;
        WebhookDelivery::where('status', 'pending')
            ->where('next_attempt_at', '<=', now()->subMinute())
            ->whereHas('endpoint', fn ($q) => $q->where('active', true))
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$requeued) {
                foreach ($rows as $d) {
                    // Push the retry time forward so the next run doesn't queue it twice
                    $d->forceFill(['next_attempt_at' => now()->addMinutes(10)])->saveQuietly();
                    DeliverWebhook::dispatch($d->id);
                    $requeued++;
                }
            });
        $this->info("Re-queued {$requeued} webhook deliveries.");

        if (!$this->option('retry-only')) {
            $days = max(1, (int) config('integration.request_log_days', 90));
            $logs = ApiRequestLog::where('created_at', '<', now()->subDays($days))->delete();
            $idem = ApiIdempotencyKey::where('created_at', '<', now()->subDays(7))->delete();
            $deliveries = WebhookDelivery::whereIn('status', ['succeeded', 'failed'])->where('created_at', '<', now()->subDays($days))->delete();
            $this->info("Pruned {$logs} request logs, {$idem} idempotency keys, {$deliveries} old deliveries.");

            // Background report files are kept a few days, then removed with their row
            $reports = 0;
            \App\Models\ReportRun::where('created_at', '<', now()->subDays(\App\Models\ReportRun::KEEP_DAYS))->orderBy('id')
                ->chunkById(200, function ($runs) use (&$reports) {
                    foreach ($runs as $run) {
                        if ($run->file_path) {
                            \Illuminate\Support\Facades\Storage::disk('local')->delete($run->file_path);
                        }
                        $run->delete();
                        $reports++;
                    }
                });
            // A run stuck in "running" (worker killed) is marked failed so it can be requested again
            \App\Models\ReportRun::whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subHours(3))
                ->update(['status' => 'failed', 'error' => 'Timed out', 'finished_at' => now()]);
            $this->info("Removed {$reports} old background reports.");
        }

        return self::SUCCESS;
    }
}

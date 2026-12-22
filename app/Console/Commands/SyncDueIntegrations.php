<?php

namespace App\Console\Commands;

use App\Integrations\Contracts\SyncsData;
use App\Integrations\Support\IntegrationRegistry;
use App\Jobs\SyncIntegrationConnection;
use App\Models\Integration\IntegrationConnection;
use Illuminate\Console\Command;

/** Scheduler hook: queue a sync for every enabled connection whose provider syncs periodically and is due. */
class SyncDueIntegrations extends Command
{
    protected $signature = 'integrations:sync-due';

    protected $description = 'Queue periodic syncs for enabled integration connections that are due';

    public function handle(IntegrationRegistry $registry): int
    {
        $queued = 0;
        foreach ($registry->all() as $key => $provider) {
            if (!$provider instanceof SyncsData || !($minutes = $provider->syncIntervalMinutes())) {
                continue;
            }
            IntegrationConnection::where('provider', $key)->where('enabled', true)
                ->where(fn ($q) => $q->whereNull('last_sync_at')->orWhere('last_sync_at', '<=', now()->subMinutes($minutes)))
                ->select('id')->chunkById(500, function ($rows) use (&$queued) {
                    foreach ($rows as $row) {
                        SyncIntegrationConnection::dispatch($row->id);
                        $queued++;
                    }
                });
        }
        $this->info("Queued {$queued} syncs.");

        return self::SUCCESS;
    }
}

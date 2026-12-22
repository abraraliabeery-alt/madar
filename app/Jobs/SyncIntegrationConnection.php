<?php

namespace App\Jobs;

use App\Integrations\Support\IntegrationManager;
use App\Models\Integration\IntegrationConnection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Runs a provider's sync() for one connection; a failure is retried with growing delays. */
class SyncIntegrationConnection implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public int $connectionId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(IntegrationManager $manager): void
    {
        $connection = IntegrationConnection::find($this->connectionId);
        if (!$connection || !$connection->enabled) {
            return;
        }
        $result = $manager->sync($connection);
        if (!$result->ok && !str_contains($result->message, 'not available')) {
            throw new \RuntimeException('Integration sync failed: ' . $result->message);
        }
    }
}

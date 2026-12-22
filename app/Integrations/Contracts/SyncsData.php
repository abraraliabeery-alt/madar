<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\TestResult;

/** A provider that pulls/pushes data. Run by SyncIntegrationConnection (queued, retried). */
interface SyncsData
{
    public function sync(ConnectionContext $context): TestResult;

    /** Run automatically every N minutes by the scheduler; null = manual only. */
    public function syncIntervalMinutes(): ?int;
}

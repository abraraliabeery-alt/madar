<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;
use Illuminate\Http\Request;

/** A provider that receives callbacks at /api/integrations/hooks/{provider}/{connection}. */
interface HandlesWebhooks
{
    /** Verify and process the callback; return the HTTP status to answer with. */
    public function handleWebhook(ConnectionContext $context, Request $request): int;
}

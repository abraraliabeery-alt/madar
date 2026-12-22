<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;

/**
 * A provider the company connects by signing in at the service (OAuth 2.0 authorization code).
 * The company's own app credentials (client_id / client_secret) are fields of credentialSchema();
 * tokens are stored encrypted in the connection's credentials under oauth_* keys.
 */
interface UsesOAuth
{
    /** ['authorize' => url, 'token' => url, 'scopes' => [...], 'params' => [extra authorize params], 'scope_separator' => ' '] */
    public function oauthConfig(ConnectionContext $context): array;

    /**
     * After the code exchange: anything else the provider needs to remember (QuickBooks realmId,
     * Xero tenant id, Zoho organization id…). $callback = query string of the redirect.
     * @return array<string, scalar> stored as oauth_* credentials
     */
    public function afterConnect(ConnectionContext $context, array $tokens, array $callback): array;
}

<?php

namespace App\Integrations\Support;

use App\Integrations\Contracts\UsesOAuth;
use App\Models\Integration\IntegrationConnection;
use Illuminate\Support\Facades\DB;

/** Authorization-code flow with PKCE, token storage (encrypted) and refresh, shared by every OAuth provider. */
final class OAuthTokens
{
    public static function connected(?IntegrationConnection $c): bool
    {
        return $c && filled(($c->credentials ?? [])['oauth_refresh_token'] ?? null);
    }

    public static function authorizeUrl(ConnectionContext $ctx, string $redirectUri, string $state, string $verifier): string
    {
        /** @var UsesOAuth $p */
        $p = $ctx->provider;
        $cfg = $p->oauthConfig($ctx);
        $query = array_merge([
            'response_type' => 'code',
            'client_id' => (string) $ctx->get('client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => implode($cfg['scope_separator'] ?? ' ', $cfg['scopes'] ?? []),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], $cfg['params'] ?? []);

        return $cfg['authorize'] . (str_contains($cfg['authorize'], '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Exchanges the code and stores the tokens; returns an error message or null. */
    public static function complete(ConnectionContext $ctx, string $code, string $redirectUri, string $verifier, array $callback): ?string
    {
        /** @var UsesOAuth $p */
        $p = $ctx->provider;
        $cfg = $p->oauthConfig($ctx);
        $r = $ctx->http()->retries(0)->send('POST', $cfg['token'], ['form' => self::client($ctx, $cfg, [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'code_verifier' => $verifier,
        ])], 'oauth_exchange', self::basic($ctx, $cfg));
        if (!$r || !$r->successful() || !$r->json('access_token')) {
            return 'Token exchange failed' . ($r ? ' (HTTP ' . $r->status() . ($r->json('error') ? ': ' . mb_substr((string) $r->json('error'), 0, 60) : '') . ')' : '');
        }
        $tokens = (array) $r->json();
        $ctx->credentials = array_merge($ctx->credentials, self::fields($tokens));
        try {
            $extra = $p->afterConnect($ctx, $tokens, $callback);
        } catch (\Throwable $e) {
            return mb_substr($e->getMessage(), 0, 200);
        }
        foreach ($extra as $k => $v) {
            $ctx->credentials['oauth_' . $k] = $v;
        }
        $ctx->credentials['oauth_connected_at'] = now()->toIso8601String();
        self::persist($ctx);

        return null;
    }

    /** A valid access token, refreshed when it is about to expire. */
    public static function accessToken(ConnectionContext $ctx): ?string
    {
        if (blank($ctx->credentials['oauth_refresh_token'] ?? null) && blank($ctx->credentials['oauth_access_token'] ?? null)) {
            return null;
        }
        $exp = (int) ($ctx->credentials['oauth_expires_at'] ?? 0);
        if ($exp > time() + 60 && filled($ctx->credentials['oauth_access_token'] ?? null)) {
            return $ctx->credentials['oauth_access_token'];
        }
        if (blank($ctx->credentials['oauth_refresh_token'] ?? null)) {
            return null;
        }
        // one refresh at a time per connection (refresh tokens rotate at Xero / QuickBooks / Microsoft)
        return DB::transaction(function () use ($ctx) {
            if ($ctx->connection?->exists) {
                $fresh = IntegrationConnection::whereKey($ctx->connection->id)->lockForUpdate()->first();
                $ctx->credentials = (array) $fresh->credentials;
                if ((int) ($ctx->credentials['oauth_expires_at'] ?? 0) > time() + 60) {
                    return $ctx->credentials['oauth_access_token'];
                }
            }
            /** @var UsesOAuth $p */
            $p = $ctx->provider;
            $cfg = $p->oauthConfig($ctx);
            $r = $ctx->http()->send('POST', $cfg['token'], ['form' => self::client($ctx, $cfg, [
                'grant_type' => 'refresh_token', 'refresh_token' => $ctx->credentials['oauth_refresh_token'],
            ])], 'oauth_refresh', self::basic($ctx, $cfg));
            if (!$r || !$r->successful() || !$r->json('access_token')) {
                return null;
            }
            $ctx->credentials = array_merge($ctx->credentials, self::fields((array) $r->json()));
            self::persist($ctx);

            return $ctx->credentials['oauth_access_token'];
        });
    }

    public static function disconnect(IntegrationConnection $c): void
    {
        $c->credentials = array_filter((array) $c->credentials, fn ($k) => !str_starts_with((string) $k, 'oauth_'), ARRAY_FILTER_USE_KEY);
        $c->status = 'not_configured';
        $c->save();
    }

    /** Client credentials in the body, or (QuickBooks, Xero) as HTTP Basic: config 'client_auth' => 'basic'. */
    private static function client(ConnectionContext $ctx, array $cfg, array $form): array
    {
        return ($cfg['client_auth'] ?? 'body') === 'basic' ? $form
            : $form + ['client_id' => (string) $ctx->get('client_id'), 'client_secret' => (string) $ctx->get('client_secret')];
    }

    private static function basic(ConnectionContext $ctx, array $cfg): ?\Closure
    {
        return ($cfg['client_auth'] ?? 'body') === 'basic'
            ? fn ($r) => $r->withBasicAuth((string) $ctx->get('client_id'), (string) $ctx->get('client_secret'))
            : null;
    }

    private static function fields(array $t): array
    {
        $out = ['oauth_access_token' => (string) $t['access_token'], 'oauth_expires_at' => time() + (int) ($t['expires_in'] ?? 3600)];
        if (filled($t['refresh_token'] ?? null)) {
            $out['oauth_refresh_token'] = (string) $t['refresh_token'];   // kept when the service does not rotate it
        }

        return $out;
    }

    private static function persist(ConnectionContext $ctx): void
    {
        if ($ctx->connection) {
            $ctx->connection->credentials = $ctx->credentials;
            $ctx->connection->save();
        }
    }
}

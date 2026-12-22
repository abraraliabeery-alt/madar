<?php

namespace App\Http\Middleware\Integration;

use App\Models\Integration\ApiKey;
use App\Support\Integration\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Bearer-token auth for the integration API. The key fixes the company: every
 * controller reads the facility from the key, never from the request.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $ipKey = 'integration-auth-fail:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            return ApiError::make(429, 'rate_limited', 'Too many failed authentication attempts.', [], ['Retry-After' => RateLimiter::availableIn($ipKey)]);
        }

        $token = $request->bearerToken();
        $key = ApiKey::findByToken($token);

        if (!$key) {
            RateLimiter::hit($ipKey, 60);

            return ApiError::make(401, 'unauthenticated', 'Missing or invalid API key.', [], ['WWW-Authenticate' => 'Bearer']);
        }
        if ($key->isRevoked()) {
            return ApiError::make(401, 'key_revoked', 'This API key has been revoked.');
        }
        if ($key->isExpired()) {
            return ApiError::make(401, 'key_expired', 'This API key has expired.');
        }
        if (!$key->facility || !($key->facility->is_active ?? true)) {
            return ApiError::make(403, 'facility_inactive', 'The company of this key is not active.');
        }

        if (\App\Models\Integration\IntegrationSuspension::where('facility_id', $key->facility_id)->exists()) {
            return ApiError::make(403, 'api_access_suspended', 'API access for this company has been suspended by the platform. Contact support.');
        }

        $request->attributes->set('api_key', $key);

        // Per-key rate limit, applied here so it always runs after the key is known
        // (route middleware sorting could otherwise put a "throttle" before this one).
        $limitKey = 'integration-key:' . $key->id;
        $max = max(1, (int) ($key->rate_limit_per_minute ?: 120));
        if (RateLimiter::tooManyAttempts($limitKey, $max)) {
            $retry = RateLimiter::availableIn($limitKey);

            return ApiError::make(429, 'rate_limited', 'Rate limit exceeded for this API key.', [], [
                'Retry-After' => $retry, 'X-RateLimit-Limit' => $max, 'X-RateLimit-Remaining' => 0,
            ]);
        }
        RateLimiter::hit($limitKey, 60);
        $remaining = max(0, $max - RateLimiter::attempts($limitKey));

        // Throttle "last used" writes to one a minute per key
        if (!$key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        // Model hooks (audit trail, created_by) attribute the work to the key's creator, if still in the company
        if ($key->created_by && $key->creator && $key->creator->facilities()->whereKey($key->facility_id)->exists()) {
            auth()->setUser($key->creator);
        }

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $max);
        $response->headers->set('X-RateLimit-Remaining', (string) $remaining);

        return $response;
    }
}

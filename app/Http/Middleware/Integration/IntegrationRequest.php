<?php

namespace App\Http\Middleware\Integration;

use App\Models\Integration\ApiRequestLog;
use App\Support\Integration\ApiError;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Outermost layer of the integration API: forces JSON, rewrites any error into the
 * standard {"error": {...}} shape, and logs every call (key, route, status, ms, ip).
 */
class IntegrationRequest
{
    public function handle(Request $request, Closure $next)
    {
        $started = microtime(true);
        $request->headers->set('Accept', 'application/json');
        // Messages in Arabic on request (Accept-Language: ar), English otherwise
        app()->setLocale($request->getPreferredLanguage(['en', 'ar']) === 'ar' ? 'ar' : 'en');

        $response = $next($request);
        $response = self::normalize($response);
        $response->headers->set('X-Request-Id', $request->attributes->get('integration_request_id') ?? (string) \Illuminate\Support\Str::uuid());

        try {
            $key = $request->attributes->get('api_key');
            ApiRequestLog::create([
                'api_key_id' => $key?->id,
                'facility_id' => $key?->facility_id,
                'method' => $request->method(),
                'route' => mb_substr($request->route()?->uri() ?? $request->path(), 0, 191),
                'status' => $response->getStatusCode(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // logging must never break the API call
        }

        return $response;
    }

    public static function normalize($response)
    {
        $e = $response->exception ?? null;
        if (!$e) {
            return $response;
        }

        if ($e instanceof ValidationException) {
            return ApiError::make(422, 'validation_failed', 'The given data was invalid.', $e->errors());
        }
        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return ApiError::make(404, 'not_found', 'Resource not found.');
        }
        if ($e instanceof AuthorizationException) {
            return ApiError::make(403, 'forbidden', 'This action is not allowed.');
        }
        if ($e instanceof \DomainException) {
            return ApiError::make(422, 'business_rule_violation', $e->getMessage());
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return ApiError::make($status, $status === 429 ? 'rate_limited' : 'http_error', $e->getMessage() ?: 'Request failed.', [], $e->getHeaders());
        }

        return ApiError::make(500, 'server_error', 'Internal server error.');
    }
}

<?php

namespace App\Http\Middleware\Integration;

use App\Models\Integration\ApiIdempotencyKey;
use App\Support\Integration\ApiError;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Idempotency-Key on POST: the first request runs, and any retry with the same key
 * gets the stored response back (header Idempotent-Replayed: true) instead of
 * creating a second invoice or payment. Reusing a key with a different body is refused.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next)
    {
        $idemKey = trim((string) $request->header('Idempotency-Key'));
        $key = $request->attributes->get('api_key');
        if ($idemKey === '' || !$key || !$request->isMethod('POST')) {
            return $next($request);
        }
        if (mb_strlen($idemKey) > 191) {
            return ApiError::make(400, 'invalid_idempotency_key', 'Idempotency-Key must be at most 191 characters.');
        }

        $hash = hash('sha256', $request->method() . ' ' . $request->path() . "\n" . $request->getContent());
        $existing = ApiIdempotencyKey::where('api_key_id', $key->id)->where('idempotency_key', $idemKey)->first();

        if ($existing) {
            return $this->replay($existing, $hash);
        }

        try {
            $record = ApiIdempotencyKey::create(['api_key_id' => $key->id, 'idempotency_key' => $idemKey, 'request_hash' => $hash]);
        } catch (QueryException $e) {
            // Lost a race with an identical request
            $existing = ApiIdempotencyKey::where('api_key_id', $key->id)->where('idempotency_key', $idemKey)->first();

            return $existing ? $this->replay($existing, $hash) : ApiError::make(409, 'idempotency_conflict', 'A request with this Idempotency-Key is in progress.');
        }

        $response = IntegrationRequest::normalize($next($request));
        $status = $response->getStatusCode();

        if ($status >= 500 || $status === 429) {
            // Not a final answer: let the client retry with the same key
            $record->delete();
        } else {
            $record->forceFill(['status' => $status, 'response_body' => $response->getContent()])->save();
        }

        return $response;
    }

    private function replay(ApiIdempotencyKey $existing, string $hash)
    {
        if (!hash_equals($existing->request_hash, $hash)) {
            return ApiError::make(422, 'idempotency_key_reused', 'This Idempotency-Key was already used with a different request.');
        }
        if ($existing->status === null) {
            return ApiError::make(409, 'idempotency_conflict', 'A request with this Idempotency-Key is still in progress.');
        }

        return response($existing->response_body, $existing->status, [
            'Content-Type' => 'application/json',
            'Idempotent-Replayed' => 'true',
        ]);
    }
}

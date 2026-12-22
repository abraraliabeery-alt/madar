<?php

namespace App\Support\Integration;

use Illuminate\Http\JsonResponse;

/** One error shape for every integration API failure: {"error": {code, message, details}}. */
class ApiError
{
    public static function make(int $status, string $code, string $message, array $details = [], array $headers = []): JsonResponse
    {
        $body = ['error' => ['code' => $code, 'message' => $message]];
        if ($details) {
            $body['error']['details'] = $details;
        }

        return response()->json($body, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

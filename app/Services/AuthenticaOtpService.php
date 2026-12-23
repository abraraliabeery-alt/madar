<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Phone codes through Authentica (authentica.sa). Authentica creates the code, sends it and
 * checks it, so no code is stored on our side.
 */
class AuthenticaOtpService
{
    public const VALID = 'valid';

    public const INVALID = 'invalid';

    public const ERROR = 'error';

    public function isConfigured(): bool
    {
        return filled(config('services.authentica.api_key'));
    }

    /** @param  string  $phone  E.164, e.g. +9665XXXXXXXX */
    public function send(string $phone): bool
    {
        $response = $this->post('/api/v2/send-otp', [
            'method' => config('services.authentica.method', 'sms'),
            'phone' => $phone,
        ]);

        return $response !== null && $response->successful() && $response->json('success') !== false && $response->json('status') !== false;
    }

    /** VALID only on an explicit yes from Authentica; ERROR when the service itself failed. */
    public function verify(string $phone, string $code): string
    {
        $response = $this->post('/api/v2/verify-otp', ['phone' => $phone, 'otp' => $code]);

        if ($response === null || $response->serverError() || in_array($response->status(), [401, 403, 429], true)) {
            return self::ERROR;
        }

        if (!$response->successful()) {
            return self::INVALID;
        }

        $answer = $response->json('verified') ?? $response->json('data.verified') ?? $response->json('status') ?? $response->json('success');

        return $answer === true ? self::VALID : self::INVALID;
    }

    private function post(string $path, array $body): ?Response
    {
        try {
            $response = Http::timeout((int) config('services.authentica.timeout', 15))
                ->acceptJson()
                ->withHeaders(['X-Authorization' => (string) config('services.authentica.api_key')])
                ->post(rtrim((string) config('services.authentica.base_url'), '/') . $path, $body);
        } catch (\Throwable $e) {
            Log::error('Authentica unreachable', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if (!$response->successful()) {
            // never log the phone number or the code
            Log::warning('Authentica refused a request', ['path' => $path, 'http' => $response->status(), 'message' => $response->json('message')]);
        }

        return $response;
    }
}

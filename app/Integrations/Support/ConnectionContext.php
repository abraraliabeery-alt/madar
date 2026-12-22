<?php

namespace App\Integrations\Support;

use App\Integrations\Contracts\IntegrationProvider;
use App\Models\Integration\IntegrationConnection;

/**
 * What a provider gets when it runs: its credentials (company row, or platform .env values),
 * settings, the company it acts for, and an HTTP client that times out, retries and logs.
 */
final class ConnectionContext
{
    public function __construct(
        public IntegrationProvider $provider,
        public ?IntegrationConnection $connection,
        public ?int $facilityId,
        public array $credentials,
        public array $settings = [],
    ) {
    }

    public static function forConnection(IntegrationConnection $connection, IntegrationProvider $provider): self
    {
        return new self($provider, $connection, $connection->facility_id, (array) ($connection->credentials ?? []), (array) ($connection->settings ?? []));
    }

    /** Platform level: values come from config/.env (read-only). */
    public static function platform(IntegrationProvider $provider): self
    {
        return new self($provider, null, null, $provider->platformCredentials());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->credentials[$key] ?? $this->settings[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    /** Secret values of this context, so logs can scrub them anywhere they appear. */
    public function secrets(): array
    {
        $out = [];
        foreach ($this->provider->credentialSchema() as $field) {
            if ($field->secret && filled($this->credentials[$field->name] ?? null)) {
                $out[] = (string) $this->credentials[$field->name];
            }
        }

        // OAuth tokens obtained at connect time are secrets too
        foreach ($this->credentials as $k => $v) {
            if (str_starts_with((string) $k, 'oauth_') && str_contains((string) $k, 'token') && is_string($v) && $v !== '') {
                $out[] = $v;
            }
        }

        return $out;
    }

    public function http(): IntegrationHttp
    {
        return new IntegrationHttp($this);
    }

    /** Log a non-HTTP operation (SMTP, storage, file generation...). */
    public function log(string $action, bool $ok, ?string $error = null, mixed $request = null, mixed $response = null, ?int $durationMs = null): void
    {
        IntegrationHttp::writeLog($this, $action, $ok, null, $durationMs, 1, $request, $response, $error);
    }
}

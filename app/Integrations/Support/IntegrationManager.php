<?php

namespace App\Integrations\Support;

use App\Integrations\Contracts\IntegrationProvider;
use App\Integrations\Contracts\SyncsData;
use App\Models\Integration\IntegrationConnection;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\Validator;

/** Saving, testing and syncing connections — the one place the UI and jobs go through. */
class IntegrationManager
{
    public function __construct(private IntegrationRegistry $registry)
    {
    }

    public function connectionFor(?int $facilityId, string $providerKey): IntegrationConnection
    {
        return IntegrationConnection::firstOrNew(['facility_id' => $facilityId, 'provider' => $providerKey]);
    }

    /**
     * Validate input against the provider's schema and store it. A secret field left
     * blank keeps the stored value. Audited without secret values.
     */
    public function save(IntegrationProvider $provider, ?int $facilityId, array $input, ?int $userId = null): IntegrationConnection
    {
        $connection = $this->connectionFor($facilityId, $provider->key());
        $stored = (array) ($connection->credentials ?? []);

        $rules = [];
        foreach ($provider->credentialSchema() as $f) {
            $rules[$f->name] = $f->validationRules(filled($stored[$f->name] ?? null));
        }
        $data = Validator::make($input, $rules)->validate();

        $creds = $stored;
        $changed = [];
        foreach ($provider->credentialSchema() as $f) {
            $value = $data[$f->name] ?? null;
            if ($f->type === 'checkbox') {
                $value = (bool) ($input[$f->name] ?? false);
            }
            if ($f->secret && blank($value)) {
                continue; // keep existing secret
            }
            if (($creds[$f->name] ?? null) !== $value) {
                $changed[] = $f->name;
            }
            $creds[$f->name] = $value;
        }

        $wasNew = !$connection->exists;
        $connection->fill([
            'credentials' => $creds,
            'updated_by' => $userId,
        ]);
        if ($wasNew) {
            $connection->enabled = true;
        }
        if ($changed || $wasNew) {
            $connection->status = 'not_configured';   // needs a fresh test
        }
        $connection->save();

        // Audit: which fields changed, never their values when secret
        AuditTrail::event($facilityId, IntegrationConnection::class, $connection->id, $wasNew ? 'created' : 'updated', null, [
            'provider' => $provider->key(),
            'fields_changed' => $changed,
        ]);

        return $connection;
    }

    public function test(IntegrationProvider $provider, ?IntegrationConnection $connection): TestResult
    {
        $ctx = $connection ? ConnectionContext::forConnection($connection, $provider) : ConnectionContext::platform($provider);

        if ($provider->availability() !== 'available') {
            return TestResult::fail('Coming soon');
        }

        try {
            $result = $provider->testConnection($ctx);
        } catch (\Throwable $e) {
            $result = TestResult::fail(Redactor::string(mb_substr($e->getMessage(), 0, 500), $ctx->secrets()));
            $ctx->log('test_connection', false, $result->message);
        }

        if ($connection && $connection->exists) {
            $connection->forceFill([
                'last_checked_at' => now(),
                'last_check_result' => $result->toArray(),
                'status' => $connection->enabled ? ($result->ok ? 'connected' : 'error') : 'disabled',
            ])->save();
        } else {
            // Platform (.env) providers keep their last result in the cache
            cache()->forever('integrations:platform-check:' . $provider->key(), $result->toArray() + ['checked_at' => now()->toIso8601String()]);
        }

        return $result;
    }

    public function setEnabled(IntegrationConnection $connection, bool $enabled, ?int $userId = null): void
    {
        $connection->forceFill([
            'enabled' => $enabled,
            'status' => $enabled ? (($connection->last_check_result['ok'] ?? false) ? 'connected' : 'not_configured') : 'disabled',
            'updated_by' => $userId,
        ])->save();
        AuditTrail::event($connection->facility_id, IntegrationConnection::class, $connection->id, 'updated', ['enabled' => !$enabled], ['enabled' => $enabled, 'provider' => $connection->provider]);
    }

    public function sync(IntegrationConnection $connection): TestResult
    {
        $provider = $connection->providerInstance();
        if (!$provider instanceof SyncsData || !$connection->enabled) {
            return TestResult::fail('Sync not available');
        }
        $result = $provider->sync(ConnectionContext::forConnection($connection, $provider));
        $connection->forceFill(['last_sync_at' => now(), 'last_sync_result' => $result->toArray()])->save();

        return $result;
    }
}

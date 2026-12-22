<?php

namespace App\Integrations\Support;

use App\Integrations\Contracts\IntegrationProvider;

/** Sensible defaults so a new provider only fills in what is specific to it. */
abstract class AbstractProvider implements IntegrationProvider
{
    public function description(): array
    {
        return ['ar' => '', 'en' => ''];
    }

    public function scope(): string
    {
        return 'company';
    }

    public function availability(): string
    {
        return 'available';
    }

    public function platformCredentials(): array
    {
        return [];
    }

    public function docsUrl(): ?string
    {
        return null;
    }

    /** Helper: missing required credential fields, as a failed result (or null when complete). */
    protected function missing(ConnectionContext $ctx): ?TestResult
    {
        $missing = [];
        foreach ($this->credentialSchema() as $f) {
            if ($f->required && blank($ctx->get($f->name))) {
                $missing[] = $f->labelEn;
            }
        }

        return $missing ? TestResult::fail('Missing: ' . implode(', ', $missing)) : null;
    }

    /** Classify an HTTP response the same way for every provider. */
    protected function fromResponse(?\Illuminate\Http\Client\Response $r, string $okMessage = 'Connected'): TestResult
    {
        if ($r === null) {
            return TestResult::fail('Service unreachable (network error or timeout)');
        }
        if ($r->successful()) {
            return TestResult::ok($okMessage, ['http' => $r->status()]);
        }
        if (in_array($r->status(), [401, 403], true)) {
            return TestResult::fail('Credentials rejected by the service', ['http' => $r->status()]);
        }

        return TestResult::fail('Service answered HTTP ' . $r->status(), ['http' => $r->status()]);
    }
}

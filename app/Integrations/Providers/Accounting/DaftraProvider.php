<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * Daftra: an API exists, but its reference is only shown inside a Daftra account (API menu → API Docs),
 * so endpoints cannot be verified publicly. Listed as "coming soon" until the documentation is provided.
 */
class DaftraProvider extends AccountingProvider
{
    public function key(): string { return 'daftra'; }

    public function name(): array { return ['ar' => 'دفترة', 'en' => 'Daftra']; }

    public function description(): array
    {
        return ['ar' => 'قريبا: يحتاج توثيق API من داخل حساب دفترة.', 'en' => 'Coming soon: needs the API reference from inside a Daftra account.'];
    }

    public function availability(): string { return 'coming_soon'; }

    public function docsUrl(): ?string { return 'https://docs.daftra.com/'; }

    public function importable(): array { return []; }

    public function credentialSchema(): array
    {
        return [Field::text('subdomain', 'نطاق الحساب', 'Account subdomain'), Field::secret('api_key', 'مفتاح API', 'API key')];
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        return TestResult::fail('Daftra connector not available yet');
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        throw new \DomainException('Daftra connector not available yet');
    }
}

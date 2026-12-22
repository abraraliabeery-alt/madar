<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\TestResult;

/** ZATCA Fatoora Phase 2 (direct integration). Placeholder until onboarding ships; Phase 1 QR is already active. */
class ZatcaFatooraProvider extends AbstractProvider
{
    public function key(): string { return 'zatca_fatoora'; }

    public function name(): array { return ['ar' => 'زاتكا — فاتورة (المرحلة الثانية)', 'en' => 'ZATCA Fatoora (Phase 2)']; }

    public function description(): array
    {
        return [
            'ar' => 'الربط المباشر مع منصة فاتورة — قريبا. رمز QR للمرحلة الأولى مفعل على الفواتير.',
            'en' => 'Direct Fatoora integration — coming soon. Phase 1 QR is already printed on invoices.',
        ];
    }

    public function category(): string { return 'government'; }

    public function availability(): string { return 'coming_soon'; }

    public function docsUrl(): ?string { return 'https://zatca.gov.sa/en/E-Invoicing'; }

    public function credentialSchema(): array { return []; }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        return TestResult::fail('Coming soon');
    }
}

<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/** Fatora.io (or a provider with the same API) — the service App\Services\EInvoiceService submits to. */
class FatoraEInvoiceProvider extends AbstractProvider
{
    public function key(): string { return 'fatora_einvoice'; }

    public function name(): array { return ['ar' => 'مزود فوترة إلكترونية (فاتورة)', 'en' => 'E-invoice provider (Fatora)']; }

    public function description(): array
    {
        return ['ar' => 'مزود معتمد يوقع الفواتير ويرسلها لزاتكا نيابة عنك.', 'en' => 'A ZATCA-approved provider that signs and submits invoices for you.'];
    }

    public function category(): string { return 'einvoicing'; }

    public function scope(): string { return 'both'; }

    public function docsUrl(): ?string { return 'https://fatora.io'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url')->default('https://api.fatora.io/v1'),
            Field::secret('api_key', 'مفتاح الخدمة', 'API key')->required(),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter(['base_url' => config('services.fatora.base_url'), 'api_key' => config('services.fatora.api_key')]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $base = rtrim((string) $ctx->get('base_url', 'https://api.fatora.io/v1'), '/');
        $r = $ctx->http()->send('GET', $base . '/invoices', ['query' => ['limit' => 1]], 'test_connection', fn ($req) => $req->withToken((string) $ctx->get('api_key')));

        return $this->fromResponse($r);
    }
}

<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

class MoyasarProvider extends AbstractProvider
{
    public function key(): string { return 'moyasar'; }

    public function name(): array { return ['ar' => 'ميسر — بوابة الدفع', 'en' => 'Moyasar payments']; }

    public function category(): string { return 'banking_payments'; }

    public function scope(): string { return 'platform'; }

    public function docsUrl(): ?string { return 'https://docs.moyasar.com'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url'),
            Field::secret('api_key', 'المفتاح السري', 'Secret key')->required(),
            Field::text('publishable_key', 'المفتاح العام', 'Publishable key'),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter([
            'base_url' => config('services.moyasar.base_url'),
            'api_key' => config('services.moyasar.api_key'),
            'publishable_key' => config('services.moyasar.publishable_key'),
        ]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('GET', rtrim((string) $ctx->get('base_url', 'https://api.moyasar.com/v1'), '/') . '/payments', ['query' => ['per_page' => 1]], 'test_connection',
            fn ($req) => $req->withBasicAuth((string) $ctx->get('api_key'), ''));

        return $this->fromResponse($r);
    }
}

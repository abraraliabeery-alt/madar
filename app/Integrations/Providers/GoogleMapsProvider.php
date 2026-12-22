<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

class GoogleMapsProvider extends AbstractProvider
{
    public function key(): string { return 'google_maps'; }

    public function name(): array { return ['ar' => 'خرائط Google', 'en' => 'Google Maps']; }

    public function category(): string { return 'maps'; }

    public function scope(): string { return 'platform'; }

    public function credentialSchema(): array
    {
        return [Field::secret('api_key', 'مفتاح الخدمة', 'API key')->required()];
    }

    public function platformCredentials(): array
    {
        return array_filter(['api_key' => config('services.google_maps.api_key')]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('GET', 'https://maps.googleapis.com/maps/api/geocode/json', ['query' => ['address' => 'Riyadh', 'key' => $ctx->get('api_key')]], 'test_connection');
        if ($r && $r->successful() && $r->json('status') !== 'OK') {
            return TestResult::fail('Google Maps: ' . ($r->json('status') ?? 'error') . ($r->json('error_message') ? ' — ' . $r->json('error_message') : ''));
        }

        return $this->fromResponse($r);
    }
}

<?php

namespace App\Integrations\Providers\Government;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * Wathq (Ministry of Commerce data APIs): commercial registration and national address lookups.
 * Paid per inquiry (free trial on developer.wathq.sa). Header "apiKey". Paths are settings because Wathq
 * versions them (v5, v6…): copy them from the product page of your subscription if they differ.
 */
class WathqProvider extends AbstractProvider
{
    public const DEFAULT_BASE = 'https://api.wathq.sa';

    public const DEFAULT_CR_PATH = '/v5/commercialregistration/fullinfo/{cr}';

    public const DEFAULT_ADDRESS_PATH = '/v5/commercialregistration/address/{cr}';

    public function key(): string { return 'wathq'; }

    public function name(): array { return ['ar' => 'واثق (وزارة التجارة)', 'en' => 'Wathq (Ministry of Commerce)']; }

    public function description(): array
    {
        return ['ar' => 'التحقق من السجل التجاري والعنوان الوطني للعملاء والموردين وتعبئة بياناتهم تلقائيا.', 'en' => 'Verify commercial registrations and national addresses of customers and suppliers, and auto-fill them.'];
    }

    public function category(): string { return 'government'; }

    public function scope(): string { return 'both'; }

    public function docsUrl(): ?string { return 'https://developer.wathq.sa/'; }

    public function credentialSchema(): array
    {
        return [
            Field::secret('api_key', 'مفتاح API', 'API key')->required()->help('developer.wathq.sa → My Apps → API key (subscription to Commercial Registration / National Address)'),
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url')->default(self::DEFAULT_BASE),
            Field::text('cr_path', 'مسار السجل التجاري', 'Commercial registration path')->default(self::DEFAULT_CR_PATH),
            Field::text('address_path', 'مسار العنوان الوطني', 'National address path')->default(self::DEFAULT_ADDRESS_PATH),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter(['api_key' => config('services.wathq.api_key')]);
    }

    public function url(ConnectionContext $ctx, string $which, string $cr): string
    {
        $base = (string) $ctx->get('base_url', self::DEFAULT_BASE);
        if (!str_starts_with($base, 'https://')) {
            $base = self::DEFAULT_BASE;
        }
        $path = (string) $ctx->get($which === 'cr' ? 'cr_path' : 'address_path', $which === 'cr' ? self::DEFAULT_CR_PATH : self::DEFAULT_ADDRESS_PATH);

        return rtrim($base, '/') . '/' . ltrim(str_replace('{cr}', rawurlencode($cr), $path), '/');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        // a lookup of a number that cannot exist: 404/400 means the key was accepted, 401/403 that it was not
        $r = $ctx->http()->retries(0)->send('GET', $this->url($ctx, 'cr', '1000000000'), [], 'test_connection', fn ($req) => $req->withHeaders(['apiKey' => (string) $ctx->get('api_key')]));
        if ($r && in_array($r->status(), [200, 400, 404], true)) {
            return TestResult::ok('API key accepted by Wathq', ['http' => $r->status()]);
        }

        return $this->fromResponse($r);
    }
}

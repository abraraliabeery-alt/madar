<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

class OpenAiProvider extends AbstractProvider
{
    public function key(): string { return 'openai'; }

    public function name(): array { return ['ar' => 'OpenAI', 'en' => 'OpenAI']; }

    public function category(): string { return 'ai'; }

    public function scope(): string { return 'platform'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url'),
            Field::secret('api_key', 'مفتاح الخدمة', 'API key')->required(),
            Field::text('model', 'النموذج', 'Model'),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter(['base_url' => config('services.openai.base_url'), 'api_key' => config('services.openai.key'), 'model' => config('services.openai.model')]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('GET', rtrim((string) $ctx->get('base_url', 'https://api.openai.com/v1'), '/') . '/models', [], 'test_connection',
            fn ($req) => $req->withToken((string) $ctx->get('api_key')));

        return $this->fromResponse($r);
    }
}

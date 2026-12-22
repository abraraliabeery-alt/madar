<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

class AnthropicProvider extends AbstractProvider
{
    public function key(): string { return 'anthropic'; }

    public function name(): array { return ['ar' => 'Anthropic (Claude)', 'en' => 'Anthropic (Claude)']; }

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
        return array_filter([
            'base_url' => config('ai_chat.providers.anthropic.base_url'),
            'api_key' => config('ai_chat.providers.anthropic.api_key'),
            'model' => config('ai_chat.providers.anthropic.model'),
        ]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('GET', rtrim((string) $ctx->get('base_url', 'https://api.anthropic.com/v1'), '/') . '/models', ['query' => ['limit' => 1]], 'test_connection',
            fn ($req) => $req->withHeaders(['x-api-key' => (string) $ctx->get('api_key'), 'anthropic-version' => '2023-06-01']));

        return $this->fromResponse($r);
    }
}

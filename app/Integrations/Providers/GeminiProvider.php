<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

class GeminiProvider extends AbstractProvider
{
    public function key(): string { return 'gemini'; }

    public function name(): array { return ['ar' => 'Google Gemini', 'en' => 'Google Gemini']; }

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
            'base_url' => config('ai_chat.providers.gemini.base_url'),
            'api_key' => config('ai_chat.providers.gemini.api_key'),
            'model' => config('ai_chat.providers.gemini.model'),
        ]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('GET', rtrim((string) $ctx->get('base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/') . '/models',
            ['query' => ['key' => $ctx->get('api_key'), 'pageSize' => 1]], 'test_connection');

        return $this->fromResponse($r);
    }
}

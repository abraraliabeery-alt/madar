<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/** WhatsApp through UltraMsg (same API as App\Services\WhatsAppService). Test = instance status. */
class WhatsAppProvider extends AbstractProvider
{
    public function key(): string { return 'whatsapp_ultramsg'; }

    public function name(): array { return ['ar' => 'واتساب (UltraMsg)', 'en' => 'WhatsApp (UltraMsg)']; }

    public function description(): array
    {
        return ['ar' => 'إرسال الإشعارات والتذكيرات عبر واتساب.', 'en' => 'Send notifications and reminders over WhatsApp.'];
    }

    public function category(): string { return 'messaging'; }

    public function scope(): string { return 'both'; }

    public function docsUrl(): ?string { return 'https://docs.ultramsg.com'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url')->default('https://api.ultramsg.com'),
            Field::text('instance_id', 'رقم النسخة', 'Instance ID')->required(),
            Field::secret('token', 'الرمز', 'Token')->required(),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter([
            'base_url' => config('services.ultramsg.base_url'),
            'instance_id' => config('services.ultramsg.instance_id'),
            'token' => config('services.ultramsg.token'),
        ]);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $url = rtrim((string) $ctx->get('base_url', 'https://api.ultramsg.com'), '/') . '/' . $ctx->get('instance_id') . '/instance/status';
        $r = $ctx->http()->send('GET', $url, ['query' => ['token' => $ctx->get('token')]], 'test_connection');
        if ($r && $r->successful() && $r->json('error')) {
            return TestResult::fail('UltraMsg: ' . (is_string($r->json('error')) ? $r->json('error') : 'rejected'));
        }

        return $this->fromResponse($r, 'Connected' . ($r?->json('status.accountStatus.status') ? ' — ' . $r->json('status.accountStatus.status') : ''));
    }
}

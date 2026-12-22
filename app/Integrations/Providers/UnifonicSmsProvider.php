<?php

namespace App\Integrations\Providers;

use App\Integrations\Contracts\HasActions;
use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/** Unifonic SMS (same API as App\Services\UnifonicSmsService). Test = account balance call. */
class UnifonicSmsProvider extends AbstractProvider implements HasActions
{
    public function key(): string { return 'unifonic_sms'; }

    public function name(): array { return ['ar' => 'رسائل نصية — يونيفونك', 'en' => 'Unifonic SMS']; }

    public function description(): array
    {
        return ['ar' => 'رسائل التحقق والتذكير باسم المرسل الخاص بشركتك.', 'en' => 'OTP and reminder SMS under your own sender name.'];
    }

    public function category(): string { return 'messaging'; }

    public function scope(): string { return 'both'; }

    public function docsUrl(): ?string { return 'https://docs.unifonic.com'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('base_url', 'عنوان الخدمة', 'Base URL')->type('url')->default('https://api.unifonic.com'),
            Field::secret('app_sid', 'AppSid', 'AppSid')->required(),
            Field::text('sender_id', 'اسم المرسل', 'Sender ID')->required(),
        ];
    }

    public function platformCredentials(): array
    {
        return array_filter([
            'base_url' => config('services.unifonic.base_url'),
            'app_sid' => config('services.unifonic.app_sid'),
            'sender_id' => config('services.unifonic.sender_id'),
        ]);
    }

    private function base(ConnectionContext $ctx): string
    {
        return rtrim((string) $ctx->get('base_url', 'https://api.unifonic.com'), '/');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $r = $ctx->http()->send('POST', $this->base($ctx) . '/rest/Account/GetBalance', ['form' => ['AppSid' => $ctx->get('app_sid')]], 'test_connection');
        if ($r && $r->successful() && $r->json('success') === false) {
            return TestResult::fail('Unifonic: ' . ($r->json('message') ?? 'rejected'));
        }

        return $this->fromResponse($r, 'Connected' . ($r?->json('data.Balance') !== null ? ' — balance ' . $r->json('data.Balance') : ''));
    }

    public function actions(): array
    {
        return ['send_test' => ['إرسال رسالة تجريبية', 'Send test SMS']];
    }

    public function runAction(ConnectionContext $ctx, string $action, array $input = []): TestResult
    {
        $phone = preg_replace('/\D+/', '', (string) ($input['to'] ?? ''));
        if (strlen($phone) < 9) {
            return TestResult::fail('A valid phone number is required');
        }
        $r = $ctx->http()->retries(0)->send('POST', $this->base($ctx) . (string) config('services.unifonic.send_path', '/rest/Messages/Send'), ['form' => [
            'AppSid' => $ctx->get('app_sid'), 'SenderID' => $ctx->get('sender_id'), 'Recipient' => $phone,
            'Body' => 'Test message from Madar', 'responseType' => 'JSON',
        ]], 'send_test');

        return $this->fromResponse($r, 'Test SMS sent');
    }
}

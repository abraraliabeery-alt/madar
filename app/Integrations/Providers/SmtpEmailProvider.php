<?php

namespace App\Integrations\Providers;

use App\Integrations\Contracts\HasActions;
use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;
use App\Mail\IntegrationTestMail;
use Illuminate\Support\Facades\Mail;

/** The company's own mail server: test = deliver a short message through it. */
class SmtpEmailProvider extends AbstractProvider implements HasActions
{
    public function key(): string { return 'smtp_email'; }

    public function name(): array { return ['ar' => 'بريد إلكتروني (SMTP)', 'en' => 'Email (SMTP)']; }

    public function description(): array
    {
        return ['ar' => 'إرسال الفواتير والإشعارات من بريد شركتك.', 'en' => 'Send invoices and notifications from your own mail server.'];
    }

    public function category(): string { return 'messaging'; }

    public function scope(): string { return 'both'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('host', 'الخادم', 'Host')->required(),
            Field::text('port', 'المنفذ', 'Port')->type('number')->required()->default(587),
            Field::text('encryption', 'التشفير', 'Encryption')->options(['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'None'])->default('tls'),
            Field::text('username', 'اسم المستخدم', 'Username'),
            Field::secret('password', 'كلمة المرور', 'Password'),
            Field::text('from_address', 'عنوان المرسل', 'From address')->type('email')->required(),
            Field::text('from_name', 'اسم المرسل', 'From name'),
            Field::text('test_recipient', 'بريد استلام رسالة الاختبار', 'Test recipient')->type('email'),
        ];
    }

    public function platformCredentials(): array
    {
        $m = (array) config('mail.mailers.smtp', []);

        return array_filter([
            'host' => $m['host'] ?? null, 'port' => $m['port'] ?? null, 'encryption' => $m['encryption'] ?? ($m['scheme'] ?? null),
            'username' => $m['username'] ?? null, 'password' => $m['password'] ?? null,
            'from_address' => config('mail.from.address'), 'from_name' => config('mail.from.name'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $to = $ctx->get('test_recipient') ?: (auth()->user()?->email ?: $ctx->get('from_address'));

        return $this->deliver($ctx, (string) $to, 'test_connection');
    }

    public function actions(): array
    {
        return ['send_test' => ['إرسال رسالة تجريبية', 'Send test email']];
    }

    public function runAction(ConnectionContext $ctx, string $action, array $input = []): TestResult
    {
        $to = (string) ($input['to'] ?? $ctx->get('test_recipient') ?? '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return TestResult::fail('A valid recipient email is required');
        }

        return $this->deliver($ctx, $to, 'send_test');
    }

    private function deliver(ConnectionContext $ctx, string $to, string $action): TestResult
    {
        $name = 'integration_smtp_' . ($ctx->connection?->id ?? 'platform');
        $encryption = $ctx->get('encryption', 'tls');
        config(["mail.mailers.{$name}" => [
            'transport' => 'smtp',
            'host' => $ctx->get('host'),
            'port' => (int) $ctx->get('port', 587),
            'encryption' => $encryption === 'none' ? null : $encryption,
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'username' => $ctx->get('username'),
            'password' => $ctx->get('password'),
            'timeout' => 15,
        ]]);

        $started = microtime(true);
        try {
            Mail::mailer($name)->to($to)->send(new IntegrationTestMail((string) $ctx->get('from_address'), $ctx->get('from_name')));
            $ctx->log($action, true, null, ['host' => $ctx->get('host'), 'to' => $to], 'sent', (int) ((microtime(true) - $started) * 1000));

            return TestResult::ok('Test email sent to ' . $to);
        } catch (\Throwable $e) {
            $ctx->log($action, false, $e->getMessage(), ['host' => $ctx->get('host'), 'to' => $to], null, (int) ((microtime(true) - $started) * 1000));

            return TestResult::fail('SMTP error: ' . mb_substr($e->getMessage(), 0, 300));
        }
    }
}

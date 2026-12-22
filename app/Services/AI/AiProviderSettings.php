<?php

namespace App\Services\AI;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * إعدادات مزودي الذكاء الاصطناعي (OpenAI / Claude / Gemini).
 *
 * تحفظ في جدول settings الموجود أصلا تحت المفتاح ai.providers (JSON، والمفاتيح مشفرة)،
 * فلا حاجة لأي migration. أي قيمة غير محفوظة تقرأ من .env كما كانت.
 * أي خطأ في القراءة (جدول غير موجود، تشفير تالف...) يعني: استخدم .env فقط.
 */
class AiProviderSettings
{
    public const SETTING_KEY = 'ai.providers';

    public const PROVIDERS = ['openai', 'anthropic', 'gemini'];

    public const LABELS = [
        'openai' => 'OpenAI (ChatGPT)',
        'anthropic' => 'Anthropic (Claude)',
        'gemini' => 'Google (Gemini)',
    ];

    /** النماذج الافتراضية إذا لم يحدد نموذج في الأدمن ولا في .env */
    public const DEFAULT_MODELS = [
        'openai' => 'gpt-5.4-mini',
        'anthropic' => 'claude-opus-5-5',
        'gemini' => 'gemini-flash-latest',
    ];

    public const DEFAULT_BASE_URLS = [
        'openai' => 'https://api.openai.com/v1',
        'anthropic' => 'https://api.anthropic.com',
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta',
    ];

    private static ?array $cache = null;

    /** القيم المحفوظة كما هي (المفاتيح مشفرة). */
    public static function stored(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $raw = Setting::getValue(self::SETTING_KEY);
            $data = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        } catch (Throwable $e) {
            $data = null;
        }

        return self::$cache = is_array($data) ? $data : [];
    }

    public static function save(array $data): void
    {
        Setting::setValue(self::SETTING_KEY, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** المزود الأساسي. */
    public static function primary(): string
    {
        $p = self::stored()['primary'] ?? null;
        if (! in_array($p, self::PROVIDERS, true)) {
            $p = config('ai_chat.default', 'openai');
        }

        return in_array($p, self::PROVIDERS, true) ? $p : 'openai';
    }

    /** هل ننتقل تلقائيا لمزود آخر عند فشل الأساسي؟ */
    public static function fallbackEnabled(): bool
    {
        return (bool) (self::stored()['fallback'] ?? true);
    }

    /** إعدادات مزود واحد بعد دمج الأدمن مع .env: api_key, model, base_url, enabled */
    public static function provider(string $name): array
    {
        $stored = (array) (self::stored()['providers'][$name] ?? []);
        $env = (array) config("ai_chat.providers.{$name}", []);

        $key = null;
        if (! empty($stored['api_key'])) {
            try {
                $key = Crypt::decryptString($stored['api_key']);
            } catch (Throwable $e) {
                $key = null;
            }
        }
        $key = $key ?: ($env['api_key'] ?? null);

        $model = trim((string) ($stored['model'] ?? '')) ?: (string) ($env['model'] ?? '');
        if ($model === '' || ($name === 'anthropic' && $model === 'claude-3-5-sonnet-20240620') || ($name === 'gemini' && $model === 'gemini-1.5-flash')) {
            $model = self::DEFAULT_MODELS[$name];
        }

        $base = rtrim((string) (($env['base_url'] ?? null) ?: self::DEFAULT_BASE_URLS[$name]), '/');
        if ($name === 'anthropic') {
            // The Anthropic SDK adds /v1 itself
            $base = preg_replace('#/v1$#', '', $base);
        }

        return [
            'api_key' => $key ?: null,
            'model' => $model,
            'base_url' => $base,
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'key_source' => ! empty($stored['api_key']) ? 'admin' : (! empty($env['api_key']) ? 'env' : null),
        ];
    }

    /** المزودون الجاهزون (مفعلون ولهم مفتاح) بالترتيب: الأساسي أولا ثم البقية إن كان التحويل مفعلا. */
    public static function order(?string $preferred = null): array
    {
        $primary = in_array($preferred, self::PROVIDERS, true) ? $preferred : self::primary();
        $list = [$primary];
        if (self::fallbackEnabled()) {
            foreach (self::PROVIDERS as $p) {
                if ($p !== $primary) {
                    $list[] = $p;
                }
            }
        }

        return array_values(array_filter($list, function ($p) {
            $c = self::provider($p);

            return $c['enabled'] && ! empty($c['api_key']);
        }));
    }

    public static function anyAvailable(): bool
    {
        try {
            return count(self::order()) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

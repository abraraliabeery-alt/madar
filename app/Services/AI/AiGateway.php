<?php

namespace App\Services\AI;

use Anthropic\Client as AnthropicClient;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * بوابة موحدة لكل ميزات الذكاء في المنصة.
 *
 * تستدعي المزود الأساسي المختار من الأدمن (OpenAI أو Claude أو Gemini)،
 * وإذا فشل تنتقل تلقائيا للمزود التالي المهيأ (إن كان التحويل مفعلا).
 *
 * $messages: [['role' => 'user'|'assistant', 'content' => '...'], ...]
 * $options:
 *   json        bool   اطلب ردا بصيغة JSON فقط
 *   temperature float  (يتجاهل في النماذج التي لا تدعمه)
 *   max_tokens  int
 *   timeout     int    بالثواني
 *   image       ['mime' => 'image/png', 'data' => '<base64>'] ترفق مع آخر رسالة للمستخدم
 *   provider    string مزود مفضل لهذا الطلب فقط
 *   effort      string low|medium|high (Claude فقط)
 */
class AiGateway
{
    /** آخر مزود رد فعلا (للعرض والسجلات). */
    public ?string $lastProvider = null;

    public static function available(): bool
    {
        return AiProviderSettings::anyAvailable();
    }

    public function chat(string $system, array $messages, array $options = []): string
    {
        $order = AiProviderSettings::order($options['provider'] ?? null);
        if (empty($order)) {
            throw new RuntimeException('AI configuration is missing: no provider has an API key.');
        }

        $last = null;
        foreach ($order as $provider) {
            try {
                $text = $this->callProvider($provider, $system, $messages, $options);
                if (trim($text) === '') {
                    throw new RuntimeException("Empty response from {$provider}.");
                }
                $this->lastProvider = $provider;

                return $text;
            } catch (Throwable $e) {
                $last = $e;
                Log::warning('AI provider failed, trying next', ['provider' => $provider, 'error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }

        throw new RuntimeException('All AI providers failed: '.($last?->getMessage() ?? 'unknown'), 0, $last);
    }

    /** يرجع مصفوفة من رد JSON (ويتسامح مع ```json ... ```). */
    public function json(string $system, array $messages, array $options = []): array
    {
        $text = $this->chat($system, $messages, ['json' => true] + $options);
        $decoded = self::decodeJson($text);
        if (! is_array($decoded)) {
            throw new RuntimeException('AI response is not valid JSON.');
        }

        return $decoded;
    }

    public static function decodeJson(string $text): ?array
    {
        $t = trim($text);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $t, $m)) {
            $t = $m[1];
        }
        $d = json_decode($t, true);
        if (! is_array($d)) {
            $s = strpos($t, '{');
            $e = strrpos($t, '}');
            if ($s !== false && $e !== false && $e > $s) {
                $d = json_decode(substr($t, $s, $e - $s + 1), true);
            }
        }

        return is_array($d) ? $d : null;
    }

    /** اختبار اتصال مزود واحد (لصفحة الأدمن). */
    public function test(string $provider): string
    {
        return $this->callProvider($provider, 'Reply with the single word: OK', [['role' => 'user', 'content' => 'ping']], ['max_tokens' => 2000, 'timeout' => 60, 'effort' => 'low']);
    }

    public function callProvider(string $provider, string $system, array $messages, array $options = []): string
    {
        $cfg = AiProviderSettings::provider($provider);
        if (empty($cfg['api_key'])) {
            throw new RuntimeException("{$provider} has no API key.");
        }

        $messages = $this->normalize($messages);

        return match ($provider) {
            'openai' => $this->openai($cfg, $system, $messages, $options),
            'anthropic' => $this->anthropic($cfg, $system, $messages, $options),
            'gemini' => $this->gemini($cfg, $system, $messages, $options),
            default => throw new RuntimeException("Unknown AI provider {$provider}."),
        };
    }

    /** أدوار user/assistant فقط، وأول رسالة للمستخدم، ودمج المتتالي من نفس الدور. */
    private function normalize(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            $role = ($m['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($m['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            if ($out && end($out)['role'] === $role) {
                $out[count($out) - 1]['content'] .= "\n\n".$content;
                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
        }
        if (! $out || $out[0]['role'] !== 'user') {
            array_unshift($out, ['role' => 'user', 'content' => '.']);
        }
        if (end($out)['role'] !== 'user') {
            $out[] = ['role' => 'user', 'content' => 'تابع.'];
        }

        return $out;
    }

    private function http(int $timeout)
    {
        $client = Http::timeout($timeout)->acceptJson();
        if (app()->environment('local') && ! is_file((string) ini_get('curl.cainfo'))) {
            $bundle = is_file('C:/laragon/etc/ssl/cacert.pem') ? 'C:/laragon/etc/ssl/cacert.pem' : false;
            $client = $client->withOptions(['verify' => $bundle]);
        }

        return $client;
    }

    private function openai(array $cfg, string $system, array $messages, array $o): string
    {
        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $i => $m) {
            if ($i === count($messages) - 1 && ! empty($o['image'])) {
                $msgs[] = ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $m['content']],
                    ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$o['image']['mime'].';base64,'.$o['image']['data'], 'detail' => 'high']],
                ]];
            } else {
                $msgs[] = $m;
            }
        }

        $body = ['model' => $cfg['model'], 'messages' => $msgs];
        // Reasoning models (gpt-5.x, o-series) reject custom temperature on some versions
        if (isset($o['temperature']) && ! preg_match('/^(gpt-5\.?[5-9]|gpt-6|o\d)/i', $cfg['model'])) {
            $body['temperature'] = (float) $o['temperature'];
        }
        if (! empty($o['json'])) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $res = $this->http((int) ($o['timeout'] ?? 120))
            ->withToken($cfg['api_key'])
            ->post($cfg['base_url'].'/chat/completions', $body)
            ->throw();

        return (string) Arr::get($res->json(), 'choices.0.message.content', '');
    }

    private function anthropic(array $cfg, string $system, array $messages, array $o): string
    {
        $guzzle = ['timeout' => (float) ($o['timeout'] ?? 120)];
        if (app()->environment('local') && ! is_file((string) ini_get('curl.cainfo'))) {
            $guzzle['verify'] = is_file('C:/laragon/etc/ssl/cacert.pem') ? 'C:/laragon/etc/ssl/cacert.pem' : false;
        }

        $client = new AnthropicClient(
            apiKey: $cfg['api_key'],
            baseUrl: $cfg['base_url'],
            requestOptions: ['transporter' => new GuzzleClient($guzzle), 'maxRetries' => 1],
        );

        if (! empty($o['json'])) {
            $system .= "\n\nأعد كائن JSON صالحا فقط، بلا أي نص قبله أو بعده، وبلا ```.";
        }

        $msgs = [];
        foreach ($messages as $i => $m) {
            if ($i === count($messages) - 1 && ! empty($o['image'])) {
                $msgs[] = ['role' => 'user', 'content' => [
                    ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $o['image']['mime'], 'data' => $o['image']['data']]],
                    ['type' => 'text', 'text' => $m['content']],
                ]];
            } else {
                $msgs[] = $m;
            }
        }

        $args = [
            'model' => $cfg['model'],
            'maxTokens' => (int) ($o['max_tokens'] ?? 16000),
            'system' => $system,
            'messages' => $msgs,
        ];
        // Current Claude models (Opus/Sonnet/Haiku 5.x, Fable) take an effort level instead of temperature
        if (preg_match('/^claude-(opus-5|sonnet-5|haiku-5|fable|opus-4-[678])/', $cfg['model'])) {
            $args['outputConfig'] = ['effort' => $o['effort'] ?? 'low'];
        }

        $message = $client->messages->create(...$args);

        if (($message->stopReason ?? null) === 'refusal') {
            throw new RuntimeException('Claude declined this request.');
        }

        $text = '';
        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                $text .= $block->text;
            }
        }

        return $text;
    }

    private function gemini(array $cfg, string $system, array $messages, array $o): string
    {
        $contents = [];
        foreach ($messages as $i => $m) {
            $parts = [['text' => $m['content']]];
            if ($i === count($messages) - 1 && ! empty($o['image'])) {
                $parts[] = ['inline_data' => ['mime_type' => $o['image']['mime'], 'data' => $o['image']['data']]];
            }
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => $parts];
        }

        $gen = [];
        if (isset($o['temperature'])) {
            $gen['temperature'] = (float) $o['temperature'];
        }
        if (! empty($o['json'])) {
            $gen['responseMimeType'] = 'application/json';
        }

        $body = ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => $contents];
        if ($gen) {
            $body['generationConfig'] = $gen;
        }

        $res = $this->http((int) ($o['timeout'] ?? 120))
            ->withHeaders(['x-goog-api-key' => $cfg['api_key']])
            ->post($cfg['base_url'].'/models/'.$cfg['model'].':generateContent', $body)
            ->throw();

        $text = '';
        foreach ((array) Arr::get($res->json(), 'candidates.0.content.parts', []) as $part) {
            $text .= (string) ($part['text'] ?? '');
        }

        return $text;
    }
}

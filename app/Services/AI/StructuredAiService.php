<?php

namespace App\Services\AI;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * طلبات ذكاء منظمة (JSON / نص / صورة) عبر بوابة المزودين الموحدة AiGateway.
 */
class StructuredAiService
{
    public function __construct(private ?AiGateway $gateway = null)
    {
        $this->gateway ??= new AiGateway;
    }

    public function json(string $systemPrompt, array $payload, float $temperature = 0.2): array
    {
        $content = $this->request($systemPrompt, $this->encode($payload), $temperature, true);
        $decoded = AiGateway::decodeJson($content);

        if (! is_array($decoded)) {
            throw new RuntimeException('AI response is not valid JSON.');
        }

        return $decoded;
    }

    public function text(string $systemPrompt, array $payload, float $temperature = 0.5): string
    {
        return trim($this->request($systemPrompt, $this->encode($payload), $temperature, false));
    }

    public function visionJson(string $systemPrompt, UploadedFile $file): array
    {
        $bytes = file_get_contents($file->getRealPath());
        if (! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Unable to read uploaded image.');
        }

        $content = $this->gateway->chat($systemPrompt, [
            ['role' => 'user', 'content' => 'حلل الصورة المرفقة وأعد النتيجة بصيغة JSON.'],
        ], [
            'json' => true,
            'temperature' => 0.1,
            'timeout' => (int) config('ai.cost.timeout_seconds', 45),
            'image' => ['mime' => (string) $file->getMimeType(), 'data' => base64_encode($bytes)],
        ]);

        $decoded = AiGateway::decodeJson($content);
        if (! is_array($decoded)) {
            throw new RuntimeException('AI response is not valid JSON.');
        }

        return $decoded;
    }

    private function request(string $systemPrompt, string $userPrompt, float $temperature, bool $json): string
    {
        $content = $this->gateway->chat($systemPrompt, [
            ['role' => 'user', 'content' => $userPrompt],
        ], [
            'json' => $json,
            'temperature' => $temperature,
            'timeout' => max(60, (int) config('ai.cost.timeout_seconds', 45)),
        ]);

        if (trim($content) === '') {
            throw new RuntimeException('Empty AI response.');
        }

        return $content;
    }

    private function encode(array $payload): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! is_string($encoded)) {
            throw new RuntimeException('Unable to encode AI payload.');
        }

        return $encoded;
    }
}

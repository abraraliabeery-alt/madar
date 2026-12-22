<?php

namespace App\Integrations\Support;

use App\Models\Integration\IntegrationLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The one HTTP client providers use: timeouts, retries with exponential backoff on
 * connection errors / 429 / 5xx, and one integration_logs row per call with secrets redacted.
 *
 *   $ctx->http()->send('GET', $url, ['query' => [...]], 'test_connection', fn ($r) => $r->withToken($key));
 */
final class IntegrationHttp
{
    private int $timeout = 15;

    private int $retries = 2;

    private int $baseDelayMs = 300;

    public function __construct(private ConnectionContext $context)
    {
    }

    public function timeout(int $seconds): self
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function retries(int $times, int $baseDelayMs = 300): self
    {
        $this->retries = max(0, $times);
        $this->baseDelayMs = $baseDelayMs;

        return $this;
    }

    /**
     * @param  array  $options  ['query' => [], 'json' => [], 'form' => [], 'headers' => []]
     * @param  callable|null  $configure  fn (PendingRequest $r): PendingRequest — auth etc.
     */
    public function send(string $method, string $url, array $options = [], string $action = 'request', ?callable $configure = null): ?Response
    {
        $request = Http::timeout($this->timeout)->connectTimeout(min(10, $this->timeout))->acceptJson()
            ->withHeaders(array_merge(['User-Agent' => 'Madar-Integrations/1.0'], $options['headers'] ?? []));
        if ($configure) {
            $request = $configure($request) ?? $request;
        }
        if (isset($options['form'])) {
            $request = $request->asForm();
        }

        $attempts = 0;
        $started = microtime(true);
        $response = null;
        $error = null;

        while (true) {
            $attempts++;
            try {
                $payload = $options['json'] ?? $options['form'] ?? [];
                $response = match (strtoupper($method)) {
                    'GET' => $request->get($url, ($options['query'] ?? []) ?: null),   // an empty query must not wipe the URL's own (pagination "next" links)
                    'DELETE' => $request->delete($this->withQuery($url, $options['query'] ?? []), $payload),
                    'PUT' => $request->put($this->withQuery($url, $options['query'] ?? []), $payload),
                    'PATCH' => $request->patch($this->withQuery($url, $options['query'] ?? []), $payload),
                    default => $request->post($this->withQuery($url, $options['query'] ?? []), $payload),
                };
                $error = null;
                $retryable = $response->status() === 429 || $response->serverError();
            } catch (ConnectionException $e) {
                $response = null;
                $error = $e->getMessage();
                $retryable = true;
            }

            if (!$retryable || $attempts > $this->retries) {
                break;
            }
            if (!app()->environment("testing")) {
                usleep($this->baseDelayMs * (2 ** ($attempts - 1)) * 1000);
            }
        }

        $ok = $response !== null && $response->successful();
        self::writeLog(
            $this->context, $action, $ok, $response?->status(), (int) round((microtime(true) - $started) * 1000), $attempts,
            ['method' => strtoupper($method), 'url' => $url, 'query' => $options['query'] ?? null, 'body' => $options['json'] ?? $options['form'] ?? null],
            $response ? (Str::limit((string) $response->body(), 1500, '…')) : null,
            $error ?? ($ok ? null : 'HTTP ' . $response?->status())
        );

        return $response;
    }

    private function withQuery(string $url, array $query): string
    {
        return $query ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query) : $url;
    }

    public static function writeLog(ConnectionContext $ctx, string $action, bool $ok, ?int $httpCode, ?int $durationMs, int $attempts, mixed $request, mixed $response, ?string $error, string $direction = 'out'): void
    {
        try {
            $secrets = $ctx->secrets();
            IntegrationLog::create([
                'integration_connection_id' => $ctx->connection?->id,
                'facility_id' => $ctx->facilityId,
                'provider' => $ctx->provider->key(),
                'direction' => $direction,
                'action' => mb_substr($action, 0, 100),
                'status' => $ok ? 'ok' : 'error',
                'http_code' => $httpCode,
                'duration_ms' => $durationMs,
                'attempts' => min(255, $attempts),
                'request_summary' => Redactor::summary($request, $secrets),
                'response_summary' => Redactor::summary($response, $secrets),
                'error' => $error ? Redactor::string(mb_substr($error, 0, 1000), $secrets) : null,
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // logging never breaks the integration call
        }
    }
}

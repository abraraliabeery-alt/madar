<?php

namespace App\Jobs;

use App\Models\Integration\WebhookDelivery;
use App\Models\Integration\WebhookEndpoint;
use App\Support\Integration\Webhooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/**
 * Sends one webhook delivery. A failed attempt is re-queued with exponential backoff
 * (30s, 2m, 10m, 30m, 2h, 6h, 12h); after the last one the delivery is marked failed,
 * and an endpoint that keeps failing is switched off.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Delay (seconds) before attempt n+1. Its length + 1 is the attempt limit. */
    public const BACKOFF = [30, 120, 600, 1800, 7200, 21600, 43200];

    public int $tries = 10;

    public int $timeout = 30;

    public function __construct(public int $deliveryId, public bool $manual = false)
    {
        $this->onQueue(config('integration.webhook_queue', 'default'));
    }

    public static function maxAttempts(): int
    {
        return count(self::BACKOFF) + 1;
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::with('endpoint')->find($this->deliveryId);
        if (!$delivery || $delivery->status === 'succeeded') {
            return;
        }
        $endpoint = $delivery->endpoint;
        if (!$endpoint || (!$endpoint->active && !$this->manual)) {
            $delivery->forceFill(['status' => 'failed', 'error' => 'Endpoint disabled', 'next_attempt_at' => null])->save();

            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = time();
        $attempt = $delivery->attempts + 1;
        $code = null;
        $responseBody = null;
        $error = null;

        if (!Webhooks::urlIsAllowed($endpoint->url, (int) $endpoint->facility_id)) {
            $error = 'URL not allowed (must be public https)';
        } else {
            try {
                $response = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'User-Agent' => 'Madar-Webhooks/1.0',
                        'X-Madar-Event' => $delivery->event,
                        'X-Madar-Delivery' => $delivery->event_id,
                        'X-Madar-Attempt' => (string) $attempt,
                        'X-Madar-Signature' => Webhooks::signature((string) $endpoint->secret, $body, $timestamp),
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->url);
                $code = $response->status();
                $responseBody = mb_substr((string) $response->body(), 0, 2000);
            } catch (\Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 1000);
            }
        }

        $ok = $code !== null && $code >= 200 && $code < 300;

        if ($ok) {
            $delivery->forceFill([
                'attempts' => $attempt, 'status' => 'succeeded', 'response_code' => $code, 'response_body' => $responseBody,
                'error' => null, 'delivered_at' => now(), 'next_attempt_at' => null,
            ])->save();
            if ($endpoint->consecutive_failures > 0) {
                $endpoint->forceFill(['consecutive_failures' => 0])->save();
            }

            return;
        }

        $error ??= 'HTTP ' . $code;
        $final = $this->manual || $attempt >= self::maxAttempts();
        $delay = self::BACKOFF[min($attempt - 1, count(self::BACKOFF) - 1)];

        $delivery->forceFill([
            'attempts' => $attempt,
            'status' => $final ? 'failed' : 'pending',
            'response_code' => $code,
            'response_body' => $responseBody,
            'error' => $error,
            'next_attempt_at' => $final ? null : now()->addSeconds($delay),
        ])->save();

        if ($final) {
            if (!$this->manual) {
                $this->recordEndpointFailure($endpoint);
            }

            return;
        }

        // Re-queue with backoff. (On the sync driver release() is a no-op; the retry command picks it up.)
        $this->release($delay);
    }

    private function recordEndpointFailure(WebhookEndpoint $endpoint): void
    {
        $failures = $endpoint->consecutive_failures + 1;
        $fill = ['consecutive_failures' => $failures];
        if ($failures >= WebhookEndpoint::MAX_CONSECUTIVE_FAILURES) {
            $fill += ['active' => false, 'disabled_at' => now(), 'disabled_reason' => 'Disabled after ' . $failures . ' failed deliveries in a row'];
        }
        $endpoint->forceFill($fill)->save();
    }
}

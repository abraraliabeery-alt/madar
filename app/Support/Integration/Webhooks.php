<?php

namespace App\Support\Integration;

use App\Http\Resources\Integration\EmployeeResource;
use App\Http\Resources\Integration\InvoiceResource;
use App\Http\Resources\Integration\PaymentCertificateResource;
use App\Http\Resources\Integration\PaymentResource;
use App\Http\Resources\Integration\PurchaseOrderResource;
use App\Jobs\DeliverWebhook;
use App\Models\Integration\WebhookDelivery;
use App\Models\Integration\WebhookEndpoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns domain events into webhook deliveries. Companies without an active endpoint
 * cost one cached lookup per event, so bulk work (imports, invoice runs) stays fast.
 */
class Webhooks
{
    private const RESOURCES = [
        'invoice' => InvoiceResource::class,
        'payment' => PaymentResource::class,
        'payment_certificate' => PaymentCertificateResource::class,
        'purchase_order' => PurchaseOrderResource::class,
        'employee' => EmployeeResource::class,
    ];

    private static array $memo = [];

    public static function forgetFacility(int $facilityId): void
    {
        unset(self::$memo[$facilityId]);
        Cache::forget(self::cacheKey($facilityId));
    }

    private static function cacheKey(int $facilityId): string
    {
        return 'integration:webhooks:active:' . $facilityId;
    }

    /** Does this company have any active endpoint at all? (cached) */
    public static function facilityHasEndpoints(int $facilityId): bool
    {
        return self::$memo[$facilityId] ??= (bool) Cache::remember(
            self::cacheKey($facilityId),
            300,
            fn () => WebhookEndpoint::where('facility_id', $facilityId)->where('active', true)->exists() ? 1 : 0
        );
    }

    /** Queue the event for every endpoint of the model's company that listens to it, once the transaction commits. */
    public static function dispatch(string $event, Model $model): void
    {
        $facilityId = (int) ($model->facility_id ?? 0);
        if (!$facilityId || !array_key_exists($event, WebhookEndpoint::EVENTS) || !self::facilityHasEndpoints($facilityId)) {
            return;
        }

        DB::afterCommit(function () use ($event, $model, $facilityId) {
            $endpoints = WebhookEndpoint::where('facility_id', $facilityId)->where('active', true)->get()
                ->filter(fn (WebhookEndpoint $e) => $e->listensTo($event));
            if ($endpoints->isEmpty()) {
                return;
            }

            $fresh = $model->fresh() ?? $model;
            $object = explode('.', $event)[0];
            $resource = self::RESOURCES[$object] ?? null;
            $data = $resource ? (new $resource($fresh))->resolve() : $fresh->toArray();

            foreach ($endpoints as $endpoint) {
                $eventId = (string) Str::uuid();
                $delivery = WebhookDelivery::create([
                    'webhook_endpoint_id' => $endpoint->id,
                    'facility_id' => $facilityId,
                    'event_id' => $eventId,
                    'event' => $event,
                    'payload' => [
                        'id' => $eventId,
                        'type' => $event,
                        'created_at' => now()->toIso8601String(),
                        'data' => $data,
                    ],
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                ]);
                DeliverWebhook::dispatch($delivery->id);
            }
        });
    }

    /**
     * Signature header value: t=<unix>,v1=<hex hmac_sha256(secret, "<t>.<body>")>.
     * Receivers recompute it over the raw body and reject stale timestamps.
     */
    public static function signature(string $secret, string $body, int $timestamp): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * SSRF guard: https only, public addresses only. A company the platform admin flagged
     * as on-prem (IntegrationPolicy) may also target private-network (RFC 1918) addresses;
     * loopback, link-local and cloud-metadata ranges stay blocked for everyone.
     * Local/testing environments skip the check unless $strict is passed.
     */
    public static function urlIsAllowed(string $url, ?int $facilityId = null, ?bool $strict = null): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');
        if (!$host || !in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        if (!($strict ?? !app()->environment(['local', 'testing']))) {
            return true;
        }
        if ($scheme !== 'https') {
            return false;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return false;
        }
        $allowPrivate = \App\Models\Integration\IntegrationPolicy::allowsPrivateWebhooks($facilityId);
        foreach ($ips as $ip) {
            // Reserved (loopback, link-local 169.254.x incl. metadata, 0/8, 240/4): never
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
            if (!$allowPrivate && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)) {
                return false;
            }
        }

        return true;
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Models\Contract;
use App\Models\Facility;
use App\Models\Integration\ApiKey;
use App\Models\Integration\ApiRequestLog;
use App\Models\Integration\IntegrationSuspension;
use App\Models\Integration\WebhookDelivery;
use App\Models\Integration\WebhookEndpoint;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Integration\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class IntegrationApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/integration/v1';

    /** @return array{0: User, 1: Facility} */
    private function company(): array
    {
        $owner = $this->makeFacilityUser();
        $facility = $owner->facilities()->first();
        $facility->forceFill(['owner_user_id' => $owner->id])->save();

        return [$owner, $facility];
    }

    private function key(Facility $facility, User $owner, array $scopes = ['invoices:write', 'payments:write'], array $extra = []): array
    {
        [$key, $token] = ApiKey::issue($facility->id, 'ERP', $scopes, $owner->id, $extra['expires_at'] ?? null, $extra['rate'] ?? 120);

        return [$key, $token];
    }

    private function api(string $token, array $headers = []): static
    {
        return $this->withHeaders(array_merge(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'], $headers));
    }

    private function invoice(Facility $facility, array $attrs = []): Invoice
    {
        $invoice = new Invoice();
        $invoice->forceFill(array_merge([
            'facility_id' => $facility->id,
            'created_by' => $facility->owner_user_id,
            'invoice_number' => 'INV-' . uniqid(),
            'invoice_type' => 'rent',
            'amount' => 1000,
            'net_amount' => 1000,
            'remaining_amount' => 1000,
            'status' => 'sent',
            'due_date' => now()->addMonth(),
        ], $attrs));
        $invoice->save();

        return $invoice;
    }

    // ---- authentication ----

    public function test_missing_bad_revoked_and_expired_keys_are_rejected_with_standard_shape(): void
    {
        [$owner, $facility] = $this->company();

        $this->getJson(self::BASE . '/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->api('mdr_nothing_real')->getJson(self::BASE . '/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');

        [$key, $token] = $this->key($facility, $owner);
        $this->api($token)->getJson(self::BASE . '/me')->assertOk()->assertJsonPath('data.facility.id', $facility->id);

        $key->revoke($owner->id);
        $this->api($token)->getJson(self::BASE . '/me')->assertStatus(401)->assertJsonPath('error.code', 'key_revoked');

        [, $expired] = $this->key($facility, $owner, ['invoices:read'], ['expires_at' => now()->subMinute()]);
        $this->api($expired)->getJson(self::BASE . '/me')->assertStatus(401)->assertJsonPath('error.code', 'key_expired');
    }

    public function test_token_is_stored_hashed_only(): void
    {
        [$owner, $facility] = $this->company();
        [$key, $token] = $this->key($facility, $owner);

        $this->assertStringStartsWith($key->prefix, $token);
        $raw = \DB::table('api_keys')->where('id', $key->id)->first();
        foreach ((array) $raw as $value) {
            $this->assertNotSame($token, $value);
        }
        $this->assertSame(hash('sha256', $token), $raw->token_hash);
    }

    public function test_scopes_are_enforced_and_write_implies_read(): void
    {
        [$owner, $facility] = $this->company();
        [, $token] = $this->key($facility, $owner, ['customers:read']);

        $this->api($token)->getJson(self::BASE . '/invoices')->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->api($token)->getJson(self::BASE . '/customers')->assertOk();

        [, $writer] = $this->key($facility, $owner, ['invoices:write']);
        $this->api($writer)->getJson(self::BASE . '/invoices')->assertOk();
        $this->api($writer)->postJson(self::BASE . '/payments', [])->assertStatus(403);
    }

    public function test_suspended_company_is_blocked(): void
    {
        [$owner, $facility] = $this->company();
        [, $token] = $this->key($facility, $owner);
        IntegrationSuspension::create(['facility_id' => $facility->id, 'reason' => 'abuse']);

        $this->api($token)->getJson(self::BASE . '/me')->assertStatus(403)->assertJsonPath('error.code', 'api_access_suspended');
    }

    // ---- isolation ----

    public function test_keys_only_see_their_own_company(): void
    {
        [$ownerA, $a] = $this->company();
        [$ownerB, $b] = $this->company();
        $mine = $this->invoice($a);
        $theirs = $this->invoice($b);
        [, $token] = $this->key($a, $ownerA, ['invoices:read']);

        $ids = collect($this->api($token)->getJson(self::BASE . '/invoices')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($mine->id));
        $this->assertFalse($ids->contains($theirs->id));

        $this->api($token)->getJson(self::BASE . '/invoices/' . $theirs->id)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    public function test_writes_cannot_reference_another_company(): void
    {
        [$ownerA, $a] = $this->company();
        [$ownerB, $b] = $this->company();
        $foreignInvoice = $this->invoice($b);
        $product = $this->makeActiveProduct();
        $contract = new Contract();
        $contract->forceFill(['contract_type' => 'rent', 'owner_id' => $ownerB->id, 'product_id' => $product->id, 'user_id' => $ownerB->id, 'facility_id' => $b->id, 'status' => 'active', 'total_amount' => 1000])->save();
        [, $token] = $this->key($a, $ownerA);

        $this->api($token)->postJson(self::BASE . '/payments', [
            'invoice_id' => $foreignInvoice->id, 'method' => 'cash', 'amount' => 10, 'payment_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['invoice_id']]]);

        $this->api($token)->postJson(self::BASE . '/invoices', [
            'contract_id' => $contract->id, 'type' => 'rent', 'amount' => 100, 'due_date' => now()->addWeek()->toDateString(),
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['contract_id']]]);

        $this->assertSame(1000.0, (float) $foreignInvoice->fresh()->remaining_amount);
    }

    // ---- create + resources ----

    public function test_create_invoice_computes_vat_and_logs_the_call(): void
    {
        [$owner, $facility] = $this->company();
        [$key, $token] = $this->key($facility, $owner);

        $res = $this->api($token)->postJson(self::BASE . '/invoices', [
            'type' => 'sale', 'amount' => 1000, 'discount_amount' => 100, 'tax_rate' => 0.15,
            'due_date' => now()->addWeek()->toDateString(), 'kind' => 'simplified',
        ])->assertStatus(201);

        $res->assertJsonPath('data.tax_amount', '135.00')->assertJsonPath('data.total', '1035.00');
        $this->assertSame('draft', Invoice::find($res->json('data.id'))->status);

        $log = ApiRequestLog::where('api_key_id', $key->id)->latest('id')->first();
        $this->assertSame(201, (int) $log->status);
        $this->assertSame($facility->id, (int) $log->facility_id);
    }

    public function test_validation_errors_use_the_standard_shape(): void
    {
        [$owner, $facility] = $this->company();
        [, $token] = $this->key($facility, $owner);

        $this->api($token)->postJson(self::BASE . '/invoices', ['type' => 'nope'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['type', 'amount', 'due_date']]]);

        $this->api($token)->getJson(self::BASE . '/nowhere')->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    public function test_cursor_pagination_and_updated_since(): void
    {
        [$owner, $facility] = $this->company();
        foreach (range(1, 5) as $i) {
            $inv = $this->invoice($facility);
            \DB::table('invoices')->where('id', $inv->id)->update(['updated_at' => now()->subDays(10 - $i)]);
        }
        [, $token] = $this->key($facility, $owner, ['invoices:read']);

        $page1 = $this->api($token)->getJson(self::BASE . '/invoices?limit=2')->assertOk();
        $this->assertCount(2, $page1->json('data'));
        $this->assertTrue($page1->json('meta.has_more'));
        $page2 = $this->api($token)->getJson(self::BASE . '/invoices?limit=2&cursor=' . $page1->json('meta.next_cursor'))->assertOk();
        $this->assertEmpty(array_intersect(collect($page1->json('data'))->pluck('id')->all(), collect($page2->json('data'))->pluck('id')->all()));

        $recent = $this->api($token)->getJson(self::BASE . '/invoices?updated_since=' . urlencode(now()->subDays(6)->toIso8601String()))->assertOk();
        $this->assertCount(2, $recent->json('data'));
    }

    // ---- idempotency ----

    public function test_idempotency_key_replays_and_rejects_reuse_with_other_body(): void
    {
        [$owner, $facility] = $this->company();
        [, $token] = $this->key($facility, $owner);
        $body = ['type' => 'sale', 'amount' => 500, 'due_date' => now()->addWeek()->toDateString(), 'kind' => 'simplified'];

        $first = $this->api($token, ['Idempotency-Key' => 'abc-1'])->postJson(self::BASE . '/invoices', $body)->assertStatus(201);
        $second = $this->api($token, ['Idempotency-Key' => 'abc-1'])->postJson(self::BASE . '/invoices', $body)->assertStatus(201);

        $second->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Invoice::where('facility_id', $facility->id)->count());

        $this->api($token, ['Idempotency-Key' => 'abc-1'])->postJson(self::BASE . '/invoices', ['amount' => 9] + $body)
            ->assertStatus(422)->assertJsonPath('error.code', 'idempotency_key_reused');
    }

    // ---- rate limit ----

    public function test_rate_limit_per_key(): void
    {
        [$owner, $facility] = $this->company();
        [$key, $token] = $this->key($facility, $owner, ['invoices:read'], ['rate' => 2]);
        [, $other] = $this->key($facility, $owner, ['invoices:read'], ['rate' => 2]);

        $this->api($token)->getJson(self::BASE . '/me')->assertOk();
        $this->api($token)->getJson(self::BASE . '/me')->assertOk();
        $this->api($token)->getJson(self::BASE . '/me')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');

        // Another key of the same company has its own budget
        $this->api($other)->getJson(self::BASE . '/me')->assertOk();
        $this->assertSame(1, ApiRequestLog::where('api_key_id', $key->id)->where('status', 429)->count());
    }

    // ---- webhooks ----

    private function endpoint(Facility $facility, array $events = ['*'], string $url = 'https://erp.example.com/hook'): WebhookEndpoint
    {
        return WebhookEndpoint::create(['facility_id' => $facility->id, 'url' => $url, 'secret' => 'whsec_test_secret_123456', 'events' => $events, 'active' => true]);
    }

    public function test_webhook_is_signed_and_only_sent_to_the_owning_company(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        [$ownerA, $a] = $this->company();
        [$ownerB, $b] = $this->company();
        $this->endpoint($a, ['invoice.created']);
        $this->endpoint($b, ['invoice.created'], 'https://other.example.com/hook');
        [, $token] = $this->key($a, $ownerA);

        $this->api($token)->postJson(self::BASE . '/invoices', ['type' => 'sale', 'amount' => 100, 'due_date' => now()->addWeek()->toDateString(), 'kind' => 'simplified'])->assertStatus(201);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) {
            if ($r->url() !== 'https://erp.example.com/hook') {
                return false;
            }
            preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $r->header('X-Madar-Signature')[0] ?? '', $m);
            $expected = hash_hmac('sha256', $m[1] . '.' . $r->body(), 'whsec_test_secret_123456');

            return $m && hash_equals($expected, $m[2]) && $r->header('X-Madar-Event')[0] === 'invoice.created'
                && json_decode($r->body(), true)['data']['type'] === 'sale';
        });
        $this->assertSame('succeeded', WebhookDelivery::where('facility_id', $a->id)->first()->status);
        $this->assertSame(0, WebhookDelivery::where('facility_id', $b->id)->count());
    }

    public function test_webhook_retries_with_backoff_then_succeeds(): void
    {
        Http::fakeSequence()->push('err', 500)->push('err', 503)->push('ok', 200);
        [, $facility] = $this->company();
        $this->endpoint($facility, ['invoice.cancelled']);
        $invoice = $this->invoice($facility, ['status' => 'draft']);

        $invoice->cancel('test');               // fires invoice.cancelled → first attempt (500)
        $delivery = WebhookDelivery::where('event', 'invoice.cancelled')->firstOrFail();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertTrue($delivery->next_attempt_at->between(now()->addSeconds(25), now()->addSeconds(35)));

        (new DeliverWebhook($delivery->id))->handle();
        $delivery->refresh();
        $this->assertSame(2, $delivery->attempts);
        $this->assertTrue($delivery->next_attempt_at->between(now()->addSeconds(115), now()->addSeconds(125)));

        (new DeliverWebhook($delivery->id))->handle();
        $this->assertSame('succeeded', $delivery->fresh()->status);
        $this->assertSame(3, $delivery->fresh()->attempts);
    }

    public function test_endpoint_is_disabled_after_repeated_final_failures(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        [, $facility] = $this->company();
        $endpoint = $this->endpoint($facility);
        $endpoint->forceFill(['consecutive_failures' => WebhookEndpoint::MAX_CONSECUTIVE_FAILURES - 1])->save();

        $delivery = WebhookDelivery::create([
            'webhook_endpoint_id' => $endpoint->id, 'facility_id' => $facility->id, 'event_id' => (string) \Str::uuid(),
            'event' => 'invoice.created', 'payload' => ['id' => 'x'], 'status' => 'pending', 'attempts' => DeliverWebhook::maxAttempts() - 1,
        ]);
        (new DeliverWebhook($delivery->id))->handle();

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertFalse($endpoint->fresh()->active);
        $this->assertNotNull($endpoint->fresh()->disabled_at);
    }

    public function test_payment_marks_invoice_paid_and_emits_both_events(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        [$owner, $facility] = $this->company();
        $invoice = $this->invoice($facility, ['amount' => 200, 'net_amount' => 200, 'remaining_amount' => 200]);
        $this->endpoint($facility, ['payment.created', 'invoice.paid']);
        [, $token] = $this->key($facility, $owner);

        $this->api($token)->postJson(self::BASE . '/payments', [
            'invoice_id' => $invoice->id, 'method' => 'bank_transfer', 'amount' => 300, 'payment_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['amount']]]);

        $this->api($token)->postJson(self::BASE . '/payments', [
            'invoice_id' => $invoice->id, 'method' => 'bank_transfer', 'amount' => 200, 'payment_date' => now()->toDateString(),
        ])->assertStatus(201);

        $this->assertSame('paid', $invoice->fresh()->status);
        $events = WebhookDelivery::where('facility_id', $facility->id)->pluck('event')->sort()->values()->all();
        $this->assertSame(['invoice.paid', 'payment.created'], $events);
    }

    public function test_companies_without_endpoints_create_no_deliveries(): void
    {
        Http::fake();
        [, $facility] = $this->company();
        $this->invoice($facility);
        $this->assertSame(0, WebhookDelivery::count());
        Http::assertNothingSent();
        $this->assertFalse(Webhooks::facilityHasEndpoints($facility->id));
    }

    public function test_public_openapi_document_is_served(): void
    {
        $this->get(self::BASE . '/openapi.yaml')->assertOk()->assertSee('openapi: 3.0.3', false);
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('integration');
        parent::tearDown();
    }
}

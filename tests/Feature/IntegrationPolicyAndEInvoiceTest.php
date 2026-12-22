<?php

namespace Tests\Feature;

use App\Integrations\Support\IntegrationManager;
use App\Integrations\Support\IntegrationRegistry;
use App\Models\Integration\IntegrationLog;
use App\Models\Integration\IntegrationPolicy;
use App\Models\Invoice;
use App\Services\EInvoiceService;
use App\Support\Integration\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationPolicyAndEInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function company(): array
    {
        $owner = $this->makeFacilityUser();
        $facility = $owner->facilities()->first();
        $facility->forceFill(['owner_user_id' => $owner->id])->save();

        return [$owner, $facility];
    }

    private function invoice(int $facilityId, int $userId): Invoice
    {
        $invoice = new Invoice();
        $invoice->forceFill([
            'facility_id' => $facilityId, 'created_by' => $userId, 'invoice_number' => 'INV-' . uniqid(),
            'invoice_type' => 'sale', 'amount' => 100, 'net_amount' => 115, 'tax_amount' => 15,
            'remaining_amount' => 115, 'status' => 'sent', 'due_date' => now()->addMonth(),
        ])->save();

        return $invoice;
    }

    public function test_einvoice_uses_company_fatora_connection_and_falls_back_to_config(): void
    {
        config(['services.fatora.api_key' => 'platform_fatora_key', 'services.fatora.base_url' => 'https://platform.fatora.test/v1']);
        Http::fake(['*' => Http::response(['uuid' => 'u-1', 'qr_code' => 'QR'], 200)]);
        [$ownerA, $a] = $this->company();
        [$ownerB, $b] = $this->company();
        $provider = app(IntegrationRegistry::class)->get('fatora_einvoice');
        app(IntegrationManager::class)->save($provider, $a->id, ['base_url' => 'https://company.fatora.test/v1', 'api_key' => 'company_a_fatora_key']);
        $service = app(EInvoiceService::class);

        $this->assertTrue($service->submit($this->invoice($a->id, $ownerA->id)));
        Http::assertSent(fn ($r) => $r->url() === 'https://company.fatora.test/v1/invoices' && $r->hasHeader('Authorization', 'Bearer company_a_fatora_key'));

        $this->assertTrue($service->submit($this->invoice($b->id, $ownerB->id)));
        Http::assertSent(fn ($r) => $r->url() === 'https://platform.fatora.test/v1/invoices' && $r->hasHeader('Authorization', 'Bearer platform_fatora_key'));

        $log = IntegrationLog::where('facility_id', $a->id)->where('action', 'submit_invoice')->firstOrFail();
        $this->assertSame('ok', $log->status);
        $this->assertStringNotContainsString('company_a_fatora_key', json_encode($log->getAttributes()));
        $this->assertSame(0, IntegrationLog::where('facility_id', $b->id)->count());
    }

    public function test_disabled_company_connection_falls_back_to_platform(): void
    {
        config(['services.fatora.api_key' => null]);
        [$owner, $facility] = $this->company();
        $provider = app(IntegrationRegistry::class)->get('fatora_einvoice');
        $conn = app(IntegrationManager::class)->save($provider, $facility->id, ['api_key' => 'company_key_x']);
        $service = app(EInvoiceService::class);

        $this->assertTrue($service->isConfigured($facility->id));
        app(IntegrationManager::class)->setEnabled($conn, false);
        $this->assertFalse($service->isConfigured($facility->id));
    }

    public function test_webhook_url_policy_blocks_private_unless_admin_allows(): void
    {
        [$owner, $facility] = $this->company();

        $this->assertFalse(Webhooks::urlIsAllowed('http://8.8.8.8/hook', $facility->id, true));        // https only
        $this->assertTrue(Webhooks::urlIsAllowed('https://8.8.8.8/hook', $facility->id, true));
        $this->assertFalse(Webhooks::urlIsAllowed('https://10.0.0.5/hook', $facility->id, true));      // private
        $this->assertFalse(Webhooks::urlIsAllowed('https://127.0.0.1/hook', $facility->id, true));     // loopback

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(route('admin.integrations.private-webhooks', $facility->id), ['allow' => 1])->assertRedirect();
        $this->assertTrue(IntegrationPolicy::allowsPrivateWebhooks($facility->id));

        $this->assertTrue(Webhooks::urlIsAllowed('https://10.0.0.5/hook', $facility->id, true));
        $this->assertTrue(Webhooks::urlIsAllowed('https://192.168.1.20/hook', $facility->id, true));
        $this->assertFalse(Webhooks::urlIsAllowed('https://127.0.0.1/hook', $facility->id, true));     // still blocked
        $this->assertFalse(Webhooks::urlIsAllowed('https://169.254.169.254/latest', $facility->id, true)); // metadata
        $this->assertFalse(Webhooks::urlIsAllowed('https://10.0.0.5/hook', null, true));                // other companies unaffected

        $this->assertTrue(DB::table('audit_logs')->where('facility_id', $facility->id)->where('auditable_type', IntegrationPolicy::class)->exists());

        // Owners cannot flip it themselves
        $this->actingAs($admin)->post(route('admin.integrations.private-webhooks', $facility->id), ['allow' => 0]);
        $this->actingAs($owner)->post(route('admin.integrations.private-webhooks', $facility->id), ['allow' => 1]);
        $this->assertFalse(IntegrationPolicy::allowsPrivateWebhooks($facility->id));
    }
}

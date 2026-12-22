<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\ZatcaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZatcaQrTest extends TestCase
{
    use RefreshDatabase;

    private function makeInvoice(string $status = 'sent'): array
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $facility->forceFill(['tax_number' => '310122393500003'])->save();

        $invoice = new Invoice();
        $invoice->forceFill([
            'facility_id' => $facility->id,
            'created_by' => $user->id,
            'invoice_number' => 'INV-' . uniqid(),
            'invoice_type' => 'sale',
            'amount' => 1000,
            'tax_amount' => 150,
            'net_amount' => 1150,
            'remaining_amount' => 1150,
            'status' => $status,
            'due_date' => now()->addMonth(),
        ]);
        $invoice->save();

        return [$user, $invoice];
    }

    // TLV encoding follows ZATCA spec: tag-length-value triplets base64-encoded
    public function test_tlv_structure_is_valid(): void
    {
        $qr = ZatcaService::tlvQr('شركة الاختبار', '310122393500003', '2025-04-01T10:00:00+03:00', '1150.00', '150.00');
        $bin = base64_decode($qr, true);
        $this->assertNotFalse($bin);

        $tags = [];
        $pos = 0;
        while ($pos < strlen($bin)) {
            $tag = ord($bin[$pos]);
            $len = ord($bin[$pos + 1]);
            $tags[$tag] = substr($bin, $pos + 2, $len);
            $pos += 2 + $len;
        }

        $this->assertSame('شركة الاختبار', $tags[1]);
        $this->assertSame('310122393500003', $tags[2]);
        $this->assertSame('1150.00', $tags[4]);
        $this->assertSame('150.00', $tags[5]);
        $this->assertCount(5, $tags);
    }

    // viewing an issued invoice generates and persists its zatca qr
    public function test_showing_issued_invoice_generates_qr(): void
    {
        [$user, $invoice] = $this->makeInvoice('sent');
        $this->assertNull($invoice->zatca_qr);

        $this->actingAs($user)->get(route('facility.invoices.show', $invoice))->assertOk();

        $this->assertNotNull($invoice->fresh()->zatca_qr);
        $this->assertSame('phase1', $invoice->fresh()->zatca_status);
    }

    // drafts carry no qr
    public function test_draft_invoice_has_no_qr(): void
    {
        [, $invoice] = $this->makeInvoice('draft');
        $this->assertNull(ZatcaService::ensureQr($invoice));
        $this->assertNull($invoice->fresh()->zatca_qr);
    }
}

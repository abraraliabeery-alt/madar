<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\ForeignPayment;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountingControlsService;
use App\Services\WithholdingTaxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ضريبة الاستقطاع على المدفوعات لغير المقيمين، والاستيراد والاحتساب العكسي والتصدير في إقرار القيمة المضافة. */
class WithholdingAndImportVatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->user->id]);
        $this->actingAs($this->user);
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->user->id);
        }
    }

    private function acc(string $code): ChartOfAccount
    {
        return ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->firstOrFail();
    }

    private function balance(string $code): float
    {
        $a = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->first();
        if (!$a) {
            return 0.0;
        }
        $net = (float) AccountingEntry::where('account_id', $a->id)->selectRaw("COALESCE(SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END),0) n")->value('n');

        return round($a->normal_balance === 'credit' ? -$net : $net, 2);
    }

    private function pay(array $o = []): void
    {
        $this->post(route('facility.accounting.foreign-payments.store'), array_merge([
            'payment_date' => now()->startOfMonth()->addDays(4)->toDateString(), 'payee_name' => 'Consult LLC', 'payee_country' => 'ae',
            'payment_type' => 'technical_services', 'gross_amount' => 10000, 'expense_account_id' => $this->acc('5100')->id,
            'paid_from_account_id' => $this->acc('1200')->id, 'vat_treatment' => 'none',
        ], $o))->assertSessionHasNoErrors();
    }

    public function test_default_rates_and_company_override(): void
    {
        $f = $this->facility->id;
        $this->assertEquals(0.05, WithholdingTaxService::rate($f, 'technical_services'));
        $this->assertEquals(0.15, WithholdingTaxService::rate($f, 'royalties'));
        $this->assertEquals(0.20, WithholdingTaxService::rate($f, 'management_fees'));
        $this->assertEquals(0.05, WithholdingTaxService::rate($f, 'rent'));

        // a double-tax treaty rate for one company only
        $this->post(route('facility.accounting.foreign-payments.rates'), ['rates' => ['royalties' => 10]])->assertSessionHasNoErrors();
        $this->assertEquals(0.10, WithholdingTaxService::rate($f, 'royalties'));
        $other = $this->makeFacilityUser()->facilities()->first();
        $this->assertEquals(0.15, WithholdingTaxService::rate($other->id, 'royalties'));
    }

    public function test_payment_posts_gross_expense_net_bank_and_wht_payable(): void
    {
        $this->pay();
        $p = ForeignPayment::sole();
        $this->assertEquals(500, (float) $p->wht_amount);
        $this->assertEquals(9500, (float) $p->net_paid);
        $this->assertEquals(10000, $this->balance('5100'));
        $this->assertEquals(-9500, $this->balance('1200'));
        $this->assertEquals(500, $this->balance('2260'));
        $lines = AccountingEntry::where('journal_entry_id', $p->journal_entry_id)->get();
        $this->assertEquals($lines->where('entry_type', 'debit')->sum('amount'), $lines->where('entry_type', 'credit')->sum('amount'));

        // monthly return, CSV and settlement to ZATCA
        $month = $p->payment_date->format('Y-m');
        $r = app(WithholdingTaxService::class)->monthlyReturn($this->facility->id, $month);
        $this->assertEquals(500, $r['total_wht']);
        $this->assertSame($p->payment_date->copy()->addMonth()->day(10)->toDateString(), $r['due_date']);
        $csv = $this->get(route('facility.accounting.foreign-payments.export', ['month' => $month]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Consult LLC', $csv);
        $this->assertStringContainsString('500.00', $csv);

        $this->post(route('facility.accounting.foreign-payments.settle'), ['month' => $month, 'paid_from_account_id' => $this->acc('1200')->id, 'date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->balance('2260'));
        $this->assertNotNull($p->fresh()->wht_settlement_journal_id);
        // settled payments can't be reversed
        $this->post(route('facility.accounting.foreign-payments.reverse', $p))->assertSessionHas('error');
        $this->get(route('facility.accounting.foreign-payments.index', ['month' => $month]))->assertOk()->assertSee('Consult LLC');
    }

    public function test_reverse_charge_and_customs_vat_feed_boxes_8_and_9(): void
    {
        // imported service: VAT self-assessed as output and recovered as input → net zero, box 9
        $this->pay(['vat_treatment' => 'reverse_charge']);
        $this->assertEquals(1500, $this->balance('1140'));
        $this->assertEquals(1500, $this->balance('2110'));

        // imported goods: VAT 15% paid at customs on the customs value, box 8; no withholding on goods
        $this->pay(['payment_type' => 'goods', 'gross_amount' => 20000, 'vat_treatment' => 'import_customs', 'vat_base' => 22000, 'payee_name' => 'Steel Co']);
        $goods = ForeignPayment::where('payee_name', 'Steel Co')->sole();
        $this->assertEquals(0, (float) $goods->wht_amount);
        $this->assertEquals(3300, (float) $goods->vat_amount);
        $this->assertEquals(4800, $this->balance('1140'));
        $this->assertEquals(-(9500 + 20000 + 3300), $this->balance('1200'));

        // exports go to box 4 (zero-rated)
        Invoice::create(['facility_id' => $this->facility->id, 'created_by' => $this->user->id, 'invoice_type' => 'sale', 'amount' => 7000,
            'tax_amount' => 0, 'tax_category' => 'export', 'net_amount' => 7000, 'remaining_amount' => 7000, 'status' => 'sent', 'due_date' => now()]);

        $vat = app(AccountingControlsService::class)->vatReturn($this->facility->id, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        $this->assertEquals(7000, $vat['boxes'][4]['amount']);
        $this->assertEquals(0, $vat['boxes'][3]['amount']);
        $this->assertEquals(22000, $vat['boxes'][8]['amount']);
        $this->assertEquals(3300, $vat['boxes'][8]['vat']);
        $this->assertEquals(10000, $vat['boxes'][9]['amount']);
        $this->assertEquals(1500, $vat['boxes'][9]['vat']);
        // output: reverse charge 1,500; input: 3,300 + 1,500 → net refundable 3,300
        $this->assertEquals(-3300, $vat['box13']);
    }

    public function test_company_isolation(): void
    {
        $this->pay();
        $p = ForeignPayment::sole();
        $other = $this->makeFacilityUser();
        $this->actingAs($other)->post(route('facility.accounting.foreign-payments.reverse', $p))->assertNotFound();
        $this->actingAs($other)->post(route('facility.accounting.foreign-payments.store'), [
            'payment_date' => now()->toDateString(), 'payee_name' => 'X', 'payment_type' => 'rent', 'gross_amount' => 100,
            'expense_account_id' => $this->acc('5100')->id, 'paid_from_account_id' => $this->acc('1200')->id, 'vat_treatment' => 'none',
        ])->assertSessionHasErrors(['expense_account_id', 'paid_from_account_id']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\User;
use App\Models\ZakatAssessment;
use App\Rules\SaudiVatNumber;
use App\Services\JournalService;
use App\Services\PayrollAccountingService;
use App\Services\ZakatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الامتثال السعودي: الفاتورة الضريبية بين المنشآت، نسب التأمينات حسب النظام والتاريخ، والزكاة. */
class SaudiComplianceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->user->id, 'tax_number' => '300000000000003']);
        $this->actingAs($this->user);
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->user->id);
        }
    }

    private function contract(): Contract
    {
        $client = $this->makeUser('client');
        $cityId = \Illuminate\Support\Facades\DB::table('cities')->insertGetId(['name' => 'c' . uniqid(), 'slug' => 'c' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $product = new \App\Models\Product();
        $product->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->user->id, 'city_id' => $cityId, 'is_active' => true, 'is_verified' => true])->save();
        $contract = new Contract();
        $contract->forceFill([
            'product_id' => $product->id, 'contract_type' => 'rent', 'owner_id' => $this->user->id, 'user_id' => $client->id,
            'facility_id' => $this->facility->id, 'status' => 'active', 'total_amount' => 1000,
        ])->save();

        return $contract;
    }

    // ================================================================= B2B tax invoice

    public function test_saudi_vat_number_format(): void
    {
        $this->assertTrue(SaudiVatNumber::isValid('310122393500003'));
        $this->assertFalse(SaudiVatNumber::isValid('210122393500003'));   // must start with 3
        $this->assertFalse(SaudiVatNumber::isValid('310122393500001'));   // must end with 3
        $this->assertFalse(SaudiVatNumber::isValid('31012239350003'));    // 14 digits
        $this->assertFalse(SaudiVatNumber::isValid('3101223935000A3'));
    }

    public function test_invoice_form_rejects_bad_buyer_vat_and_requires_buyer_name(): void
    {
        $payload = ['contract_id' => $this->contract()->id, 'invoice_type' => 'progress_claim', 'amount' => 1000, 'due_date' => now()->addMonth()->toDateString(), 'tax_rate' => 0.15];

        $this->post(route('facility.invoices.store'), $payload + ['buyer_name' => 'شركة', 'buyer_vat_number' => '123456789012345'])
            ->assertSessionHasErrors('buyer_vat_number');
        $this->post(route('facility.invoices.store'), $payload + ['buyer_vat_number' => '310122393500003'])
            ->assertSessionHasErrors('buyer_name');
        $this->post(route('facility.invoices.store'), $payload + ['invoice_kind' => 'standard'])
            ->assertSessionHasErrors('buyer_name');
        $this->assertSame(0, Invoice::count());
    }

    public function test_buyer_vat_makes_a_standard_tax_invoice_otherwise_simplified(): void
    {
        $contract = $this->contract();
        $payload = ['contract_id' => $contract->id, 'invoice_type' => 'progress_claim', 'amount' => 1000, 'due_date' => now()->addMonth()->toDateString(), 'tax_rate' => 0.15];

        $this->post(route('facility.invoices.store'), $payload + [
            'invoice_kind' => 'simplified', 'buyer_name' => 'وزارة الإسكان', 'buyer_vat_number' => '310122393500003',
            'buyer_cr_number' => '1010101010', 'buyer_address' => 'الرياض',
        ])->assertSessionHasNoErrors();
        $b2b = Invoice::latest('id')->first();
        $this->assertSame('standard', $b2b->invoice_kind);
        $this->assertSame('310122393500003', $b2b->buyer_vat_number);
        $this->assertSame('فاتورة ضريبية', $b2b->taxInvoiceTitle());

        $this->post(route('facility.invoices.store'), $payload)->assertSessionHasNoErrors();
        $b2c = Invoice::latest('id')->first();
        $this->assertSame('simplified', $b2c->invoice_kind);
        $this->assertSame('فاتورة ضريبية مبسطة', $b2c->taxInvoiceTitle());

        // show page prints the title and both VAT numbers on the standard invoice
        $this->post(route('facility.invoices.issue', $b2b));
        $this->get(route('facility.invoices.show', $b2b))->assertOk()
            ->assertSee('فاتورة ضريبية')->assertSee('310122393500003')->assertSee('300000000000003');
        $this->get(route('facility.invoices.show', $b2c))->assertOk()->assertSee('فاتورة ضريبية مبسطة');

        // a draft can be switched back to simplified by clearing the buyer VAT
        $this->put(route('facility.invoices.update', $b2c), $payload + ['buyer_name' => 'شركة', 'buyer_vat_number' => '399999999900003'])->assertSessionHasNoErrors();
        $this->assertSame('standard', $b2c->fresh()->invoice_kind);
        $this->put(route('facility.invoices.update', $b2c), $payload + ['invoice_kind' => 'simplified'])->assertSessionHasNoErrors();
        $this->assertSame('simplified', $b2c->fresh()->invoice_kind);
        $this->assertNull($b2c->fresh()->buyer_vat_number);
    }

    public function test_model_keeps_kind_consistent_with_buyer_vat(): void
    {
        $inv = Invoice::create([
            'facility_id' => $this->facility->id, 'created_by' => $this->user->id, 'invoice_type' => 'sale', 'amount' => 100,
            'net_amount' => 115, 'tax_amount' => 15, 'remaining_amount' => 115, 'status' => 'draft', 'due_date' => now(),
            'buyer_name' => 'X', 'buyer_vat_number' => '310122393500003',
        ]);
        $this->assertSame('standard', $inv->invoice_kind);
        $plain = Invoice::create([
            'facility_id' => $this->facility->id, 'created_by' => $this->user->id, 'invoice_type' => 'sale', 'amount' => 100,
            'net_amount' => 100, 'remaining_amount' => 100, 'status' => 'draft', 'due_date' => now(),
        ]);
        $this->assertSame('simplified', $plain->invoice_kind);
    }

    // ================================================================= GOSI

    private function employee(array $o = []): Employee
    {
        return Employee::create(array_merge([
            'facility_id' => $this->facility->id, 'nationality' => 'SA', 'basic_salary' => 10000, 'housing_allowance' => 2000,
            'transport_allowance' => 0, 'hire_date' => '2020-01-01', 'status' => 'active',
        ], $o));
    }

    public function test_legacy_saudi_stays_at_nine_percent_annuity(): void
    {
        $e = $this->employee();
        $this->assertFalse(PayrollAccountingService::isNewGosiLaw($e));
        // 12,000 × 9.75% / 11.75% in every year
        foreach (['2024-08-01', '2026-11-01', '2029-01-01'] as $d) {
            $this->assertSame([1170.0, 1410.0], PayrollAccountingService::gosi($e, 10000, 2000, $d));
        }
    }

    public function test_new_law_saudi_rate_rises_each_july(): void
    {
        $e = $this->employee(['hire_date' => '2024-09-01']);
        $this->assertTrue(PayrollAccountingService::isNewGosiLaw($e));
        $cases = [
            '2025-06-01' => [1170.0, 1410.0],   // 9% + 0.75%
            '2025-07-01' => [1230.0, 1470.0],   // 9.5%
            '2026-11-01' => [1290.0, 1530.0],   // 10%
            '2027-07-01' => [1350.0, 1590.0],   // 10.5%
            '2028-07-01' => [1410.0, 1650.0],   // 11%
            '2030-01-01' => [1410.0, 1650.0],
        ];
        foreach ($cases as $date => $expected) {
            $this->assertSame($expected, PayrollAccountingService::gosi($e, 10000, 2000, $date), $date);
        }
        // cap at 45,000 still applies: 45,000 × 10.75% / 12.75%
        $this->assertSame([4837.5, 5737.5], PayrollAccountingService::gosi($e, 50000, 10000, '2026-11-01'));
    }

    public function test_registration_date_and_explicit_flag_override_the_hire_date(): void
    {
        // hired after July 2024 but registered with GOSI before → legacy
        $moved = $this->employee(['hire_date' => '2025-01-01', 'gosi_registration_date' => '2018-05-01']);
        $this->assertFalse(PayrollAccountingService::isNewGosiLaw($moved));
        $forced = $this->employee(['hire_date' => '2019-01-01', 'gosi_law' => 'new']);
        $this->assertTrue(PayrollAccountingService::isNewGosiLaw($forced));
        $legacy = $this->employee(['hire_date' => '2025-01-01', 'gosi_law' => 'legacy']);
        $this->assertSame([1170.0, 1410.0], PayrollAccountingService::gosi($legacy, 10000, 2000, '2026-11-01'));
        // non-Saudis: employer hazards 2% only
        $expat = $this->employee(['nationality' => 'EG', 'hire_date' => '2025-01-01']);
        $this->assertSame([0.0, 240.0], PayrollAccountingService::gosi($expat, 10000, 2000, '2026-11-01'));
    }

    public function test_payroll_run_uses_the_period_rate(): void
    {
        $e = $this->employee(['hire_date' => '2024-09-01']);
        $this->post(route('facility.hr.payroll.generate'), ['period' => '2026-11'])->assertSessionHasNoErrors();
        $item = \App\Models\PayrollItem::where('employee_id', $e->id)->firstOrFail();
        $this->assertEquals(1290.0, (float) $item->gosi_employee);
        $this->assertEquals(1530.0, (float) $item->gosi_employer);
    }

    // ================================================================= Zakat

    private function post2025(string $debit, string $credit, float $amount, string $date = '2025-06-30'): void
    {
        JournalService::postLines($this->facility->id, $date, 'test', [
            ['account_code' => $debit, 'debit' => $amount, 'credit' => 0],
            ['account_code' => $credit, 'debit' => 0, 'credit' => $amount],
        ]);
    }

    private function period(int $year, string $status = 'open'): \App\Models\AccountingPeriod
    {
        return \App\Models\AccountingPeriod::updateOrCreate(
            ['facility_id' => $this->facility->id, 'period_name' => 'FY' . $year],
            ['start_date' => "$year-01-01", 'end_date' => "$year-12-31", 'period_type' => 'yearly',
             'status' => $status, 'is_current' => false, 'created_by' => $this->user->id]
        );
    }

    private function seedLedger(): void
    {
        $f = $this->facility->id;
        $this->period(2024);
        $this->period(2025);
        ChartOfAccount::ensure($f, '3100', 'رأس المال', 'Share capital', 'equity', 'equity', 'credit');
        ChartOfAccount::ensure($f, '3150', 'الاحتياطي النظامي', 'Statutory reserve', 'equity', 'equity', 'credit');
        ChartOfAccount::ensure($f, '1510', 'معدات', 'Equipment', 'asset', 'fixed_asset', 'debit');
        ChartOfAccount::ensure($f, '1590', 'مجمع إهلاك الأصول الثابتة', 'Accumulated depreciation', 'asset', 'fixed_asset', 'credit');
        ChartOfAccount::ensure($f, '2510', 'قروض تمويل المشاريع', 'Project finance loans', 'liability', 'long_term_liability', 'credit');
        ChartOfAccount::ensure($f, '2520', 'مخصص مكافأة نهاية الخدمة', 'End-of-service benefits provision', 'liability', 'long_term_liability', 'credit');
        ChartOfAccount::ensure($f, '4300', 'إيرادات عقود المقاولات', 'Contract revenue', 'revenue', 'operating_revenue', 'credit');
        ChartOfAccount::ensure($f, '5320', 'مصروف مكافأة نهاية الخدمة', 'EOS expense', 'expense', 'operating_expense', 'debit');

        // 2024: capital 1,000,000, reserve 50,000, EOS provision 40,000 (opening for 2025)
        $this->post2025('1200', '3100', 1000000, '2024-01-10');
        $this->post2025('1200', '3150', 50000, '2024-01-10');
        $this->post2025('5320', '2520', 40000, '2024-12-31');   // 2024 loss of 40,000 left unclosed

        // 2025: equipment 600,000 financed partly by a 200,000 loan; depreciation 100,000;
        // revenue 500,000; EOS paid 10,000 from the provision
        $this->post2025('1510', '1200', 600000);
        $this->post2025('1200', '2510', 200000);
        $this->post2025('5320', '1590', 100000);   // treated as expense via EOS account just to reduce profit
        $this->post2025('1300', '4300', 500000);
        $this->post2025('2520', '1200', 10000);
    }

    public function test_zakat_base_from_the_ledger(): void
    {
        $this->seedLedger();
        $lines = app(ZakatService::class)->ledgerLines($this->facility->id, 2025);

        $this->assertEquals(1000000, $lines['capital']);
        $this->assertEquals(50000, $lines['reserves']);
        $this->assertEquals(-40000, $lines['retained_earnings']);   // prior-year unclosed loss
        $this->assertEquals(30000, $lines['provisions']);            // 40,000 opening − 10,000 used
        $this->assertEquals(200000, $lines['long_term_financing']);
        $this->assertEquals(500000, $lines['net_fixed_assets']);     // 600,000 − 100,000
        $this->assertEquals(400000, $lines['net_profit']);           // 500,000 − 100,000

        $calc = ZakatService::calculate($lines, 100, 'gregorian');
        // additions: 1,000,000 + 50,000 − 40,000 + 30,000 + 200,000 + 400,000 = 1,640,000; deductions 500,000
        $this->assertEquals(1140000, $calc['zakat_base']);
        $this->assertEquals(round(1140000 * 0.025775, 2), $calc['zakat_due']);
        $this->assertEquals(28500, ZakatService::calculate($lines, 100, 'hijri')['zakat_due']);

        // Saudi share 60% → zakat on 60% of the base
        $this->assertEquals(round(1140000 * 0.6 * 0.025, 2), ZakatService::calculate($lines, 60, 'hijri')['zakat_due']);
        // financing is added only up to the deductible assets
        $this->assertEquals(0, ZakatService::calculate(['long_term_financing' => 500000, 'net_profit' => 10] , 100, 'hijri')['financing_added']);
        // base never below adjusted net profit
        $this->assertEquals(300000, ZakatService::calculate(['net_profit' => 300000, 'net_fixed_assets' => 900000], 100, 'hijri')['zakat_base']);
    }

    public function test_zakat_compute_override_post_and_export_through_the_screen(): void
    {
        $this->seedLedger();
        $this->get(route('facility.accounting.zakat.index', ['year' => 2025]))->assertOk()->assertSee('إقرار الزكاة');

        $this->post(route('facility.accounting.zakat.compute'), [
            'year' => 2025, 'method' => 'hijri', 'saudi_ownership_pct' => 100,
            'overrides' => ['long_term_investments' => 140000, 'capital' => ''],
        ])->assertSessionHasNoErrors();
        $a = ZakatAssessment::where('facility_id', $this->facility->id)->where('fiscal_year', 2025)->sole();
        $this->assertEquals(['long_term_investments' => 140000], $a->overrides);
        // deductions 640,000 → base 1,640,000 − 640,000 = 1,000,000 → 2.5% = 25,000
        $this->assertEquals(1000000, (float) $a->zakat_base);
        $this->assertEquals(25000, (float) $a->zakat_due);

        $this->post(route('facility.accounting.zakat.post', $a))->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertTrue($a->isPosted());
        $lines = AccountingEntry::where('journal_entry_id', $a->journal_entry_id)->get();
        $this->assertEquals(25000, $lines->where('entry_type', 'debit')->sum('amount'));
        $this->assertEquals(25000, $lines->where('entry_type', 'credit')->sum('amount'));
        $this->assertSame('5950', $lines->firstWhere('entry_type', 'debit')->account->account_code);
        $this->assertSame('2250', $lines->firstWhere('entry_type', 'credit')->account->account_code);
        $this->assertSame('2025-12-31', $lines->first()->entry_date->toDateString());

        // a posted assessment can't be recomputed; the booked zakat is added back to profit on recompute
        $this->post(route('facility.accounting.zakat.compute'), ['year' => 2025, 'method' => 'hijri'])->assertSessionHas('error');
        $this->post(route('facility.accounting.zakat.unpost', $a))->assertSessionHasNoErrors();
        $this->assertFalse($a->fresh()->isPosted());

        $csv = $this->get(route('facility.accounting.zakat.export', $a))->assertOk()->streamedContent();
        $this->assertStringContainsString('الزكاة المستحقة', $csv);
        $this->assertStringContainsString('25000.00', $csv);
    }

    public function test_zakat_respects_closed_periods_and_company_isolation(): void
    {
        $this->seedLedger();
        $a = app(ZakatService::class)->compute($this->facility, 2025, 'hijri');
        $this->period(2025, 'locked');
        $this->post(route('facility.accounting.zakat.post', $a))->assertSessionHas('error');
        $this->assertFalse($a->fresh()->isPosted());

        $other = $this->makeFacilityUser();
        $this->actingAs($other)->post(route('facility.accounting.zakat.post', $a))->assertNotFound();
        $this->actingAs($other)->get(route('facility.accounting.zakat.export', $a))->assertNotFound();
    }
}

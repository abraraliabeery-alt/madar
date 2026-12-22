<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Employee;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\PayrollRun;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\AccountingControlsService;
use App\Services\CashFlowStatementService;
use App\Services\ConsolidationService;
use App\Services\FixedAssetService;
use App\Services\PayrollAccountingService;
use App\Services\TaxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تصنيف ضريبة القيمة المضافة، قائمة التدفقات النقدية غير المباشرة، نهاية الخدمة والتأمينات، والاستبعاد البيني في التوحيد. */
class TaxCashFlowPayrollTest extends TestCase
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

    private function acc(string $code, ?int $facilityId = null): ChartOfAccount
    {
        return ChartOfAccount::where('facility_id', $facilityId ?? $this->facility->id)->where('account_code', $code)->firstOrFail();
    }

    private function invoice(string $type, float $amount, string $category, float $tax = 0): Invoice
    {
        return Invoice::create([
            'facility_id' => $this->facility->id, 'created_by' => $this->user->id, 'invoice_number' => 'T-' . uniqid(),
            'invoice_type' => $type, 'amount' => $amount, 'tax_amount' => $tax, 'tax_category' => $category,
            'net_amount' => $amount + $tax, 'remaining_amount' => $amount + $tax, 'status' => 'sent', 'due_date' => now()->addMonth(),
        ]);
    }

    public function test_vat_rate_comes_from_the_company_tax_rates(): void
    {
        $this->assertEquals(15.0, TaxService::standardRate($this->facility->id));
        TaxRate::create(['tax_name' => 'VAT', 'tax_code' => 'VAT-' . uniqid(), 'rate' => 0.15, 'tax_type' => 'vat', 'calculation_method' => 'percentage',
            'is_active' => true, 'effective_from' => '2020-07-01', 'facility_id' => $this->facility->id, 'created_by' => $this->user->id]);
        $this->assertEquals(15.0, TaxService::standardRate($this->facility->id));
        $this->assertEquals(0.0, TaxService::rateFor($this->facility->id, 'exempt'));
        $this->assertEquals(150.0, TaxService::vat($this->facility->id, 1000));
    }

    public function test_vat_return_boxes_by_category_and_input_vat_apportionment(): void
    {
        $this->invoice('sale', 1000, 'standard', 150);
        $this->invoice('rent', 500, 'exempt');            // residential rent → box 5
        $this->invoice('sale', 300, 'zero_rated');        // export → box 3
        $this->invoice('sale', 200, 'out_of_scope');      // not in the return
        $this->invoice('purchase', 400, 'standard', 60);

        $r = app(AccountingControlsService::class)->vatReturn($this->facility->id, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        $this->assertEquals(1000, $r['boxes'][1]['amount']);
        $this->assertEquals(150, $r['boxes'][1]['vat']);
        $this->assertEquals(300, $r['boxes'][3]['amount']);
        $this->assertEquals(500, $r['boxes'][5]['amount']);
        $this->assertEquals(1800, $r['boxes'][6]['amount']);
        $this->assertEquals(60, $r['boxes'][7]['vat']);

        // taxable 1,300 of 1,800 → 72.22% of input VAT 60 is recoverable
        $this->assertEquals(72.22, $r['apportionment']['ratio']);
        $this->assertEquals(43.33, $r['apportionment']['recoverable']);
        $this->assertEquals(round(150 - 43.33, 2), $r['box13']);

        $this->get(route('facility.accounting.vat', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()]))->assertOk()->assertSee('تخصيص ضريبة المدخلات');
    }

    public function test_indirect_cash_flow_reconciles_to_cash_movement(): void
    {
        // capital in, sales on credit and partly collected, expenses paid, a vehicle bought and depreciated, a loan
        \App\Services\FiscalYearService::ensureAccounts($this->facility->id);
        ChartOfAccount::ensure($this->facility->id, '2510', 'قروض طويلة الأجل', 'Long-term loans', 'liability', 'long_term_liability', 'credit');
        $dbl = fn ($dr, $cr, $amt, $date) => AccountingEntry::createDoubleEntry($this->acc($dr)->id, $this->acc($cr)->id, $amt, 'test', $this->facility->id, null, 'manual', null, null, null, $this->user->id, $date);
        $dbl('1200', '3100', 100000, '2026-01-05');
        $dbl('1300', '4100', 40000, '2026-02-01');
        $dbl('1200', '1300', 25000, '2026-02-20');
        $dbl('5100', '1200', 10000, '2026-02-25');
        $dbl('1200', '2510', 50000, '2026-03-01');
        $fa = app(FixedAssetService::class);
        $veh = $fa->ensureCategories($this->facility->id)->firstWhere('code', 'VEH');
        $fa->register($this->facility->id, ['name' => 'سيارة', 'asset_category_id' => $veh->id, 'acquisition_date' => '2026-03-01', 'cost' => 60000, 'useful_life_months' => 60, 'funding_account' => '1200']);
        $fa->runDepreciation($this->facility->id, '2026-05');   // 3 × 1,000

        $s = app(CashFlowStatementService::class)->statement($this->facility->id, '2026-01-01', '2026-06-30');
        $this->assertEquals(27000, $s['net_profit']);                 // 40,000 − 10,000 − 3,000
        $this->assertEquals(15000, $s['operating_cash_flow']);         // 27,000 + 3,000 dep − 15,000 receivables
        $this->assertEquals(-60000, $s['investing_cash_flow']);
        $this->assertEquals(150000, $s['financing_cash_flow']);
        $this->assertEquals(105000, $s['net_cash_flow']);
        $this->assertEquals(105000, $s['cash_movement']);
        $this->assertEquals(0, $s['difference']);
        $this->assertEquals(105000, $s['ending_cash'] - $s['beginning_cash']);

        $this->get(route('facility.accounting.reports.cash-flow', ['start_date' => '2026-01-01', 'end_date' => '2026-06-30']))
            ->assertOk()->assertSee('105,000.00');
    }

    public function test_gosi_shares_and_payroll_journal_by_cost_centre(): void
    {
        $saudi = Employee::create(['facility_id' => $this->facility->id, 'nationality' => 'SA', 'basic_salary' => 10000, 'housing_allowance' => 2500, 'transport_allowance' => 500, 'hire_date' => '2024-01-01', 'status' => 'active']);
        $expat = Employee::create(['facility_id' => $this->facility->id, 'nationality' => 'EG', 'basic_salary' => 4000, 'housing_allowance' => 1000, 'transport_allowance' => 0, 'hire_date' => '2024-01-01', 'status' => 'active']);
        $this->assertSame([1218.75, 1468.75], PayrollAccountingService::gosi($saudi, 10000, 2500));
        $this->assertSame([0.0, 100.0], PayrollAccountingService::gosi($expat, 4000, 1000));
        $this->assertSame([4387.5, 5287.5], PayrollAccountingService::gosi($saudi, 50000, 10000));   // capped at 45,000

        $this->post(route('facility.hr.payroll.generate'), ['period' => '2026-11']);
        $run = PayrollRun::where('facility_id', $this->facility->id)->where('period', '2026-11')->firstOrFail();
        $this->patch(route('facility.hr.payroll.status', $run), ['status' => 'approved']);
        $this->patch(route('facility.hr.payroll.status', $run), ['status' => 'paid']);
        $run->refresh();
        $this->assertNotNull($run->journal_entry_id);
        $journal = \App\Models\JournalEntry::findOrFail($run->journal_entry_id);
        $this->assertTrue($journal->isBalanced());
        $gosiPayable = (float) AccountingEntry::where('journal_entry_id', $journal->id)->where('account_id', $this->acc('2220')->id)->sum('amount');
        $this->assertEquals(1218.75 + 1468.75 + 100, $gosiPayable);
        $bank = (float) AccountingEntry::where('journal_entry_id', $journal->id)->where('account_id', $this->acc('1200')->id)->sum('amount');
        $this->assertEquals((float) $run->total_net, $bank);
    }

    public function test_end_of_service_accrual_and_resignation_settlement(): void
    {
        $e = Employee::create(['facility_id' => $this->facility->id, 'nationality' => 'SA', 'basic_salary' => 8000, 'housing_allowance' => 2000, 'transport_allowance' => 0, 'hire_date' => '2020-12-01', 'status' => 'active']);
        $svc = app(PayrollAccountingService::class);
        $journal = $svc->accrueEndOfService($this->facility->id, '2026-11');
        $this->assertNotNull($journal);
        $this->assertTrue($journal->isBalanced());
        // ~6 years: 5 × ½ month + ~1 × full month ≈ 3.5 × 10,000 (Employee::endOfService counts days / 365)
        $provision = $svc->provisionBalance($e);
        $this->assertEquals($e->endOfService(\Carbon\Carbon::parse('2026-11-30')->endOfDay())['full_amount'], $provision);
        $this->assertEqualsWithDelta(35000, $provision, 50);
        $this->assertNull($svc->accrueEndOfService($this->facility->id, '2026-11'));   // once per month

        // Resignation after 6 years: two-thirds of the award; the rest of the provision is released
        $r = $svc->settleEndOfService($e, '2026-11-30', 'resignation');
        $this->assertEqualsWithDelta(round($provision * 2 / 3, 2), $r['entitlement'], 20);
        $this->assertEquals($provision, $r['provision_used']);
        $this->assertTrue($r['journal']->isBalanced());
        $this->assertEquals(0, $svc->provisionBalance($e));
        $this->assertSame('terminated', $e->fresh()->status);
    }

    public function test_consolidation_eliminates_intercompany_balances_and_transactions(): void
    {
        $parent = $this->facility;
        $sub = Facility::create(['name' => 'Sub Co', 'slug' => 'sub-' . uniqid(), 'is_active' => true, 'owner_user_id' => $this->user->id]);
        $this->user->facilities()->attach($sub->id);
        if (!ChartOfAccount::where('facility_id', $sub->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($sub->id, $this->user->id);
        }
        ConsolidationService::ensureIntercompanyAccounts($parent->id);
        ConsolidationService::ensureIntercompanyAccounts($sub->id);
        // Sub bills the parent 20,000 for subcontract work
        AccountingEntry::createDoubleEntry($this->acc('1350', $sub->id)->id, $this->acc('4920', $sub->id)->id, 20000, 'IC', $sub->id, null, 'manual', null, null, null, $this->user->id, '2026-06-01');
        AccountingEntry::createDoubleEntry($this->acc('5920', $parent->id)->id, $this->acc('2230', $parent->id)->id, 20000, 'IC', $parent->id, null, 'manual', null, null, null, $this->user->id, '2026-06-01');
        // and an outside sale by the parent
        AccountingEntry::createDoubleEntry($this->acc('1300', $parent->id)->id, $this->acc('4100', $parent->id)->id, 50000, 'sale', $parent->id, null, 'manual', null, null, null, $this->user->id, '2026-06-01');

        $svc = app(ConsolidationService::class);
        $r = $svc->report($svc->companies($this->user), '2026-01-01', '2026-12-31');
        $this->assertEquals(70000, $r['pl']['revenue']['total']);
        $this->assertEquals(50000, $r['pl']['revenue']['consolidated']);
        $this->assertEquals(50000, $r['net_consolidated']);
        $this->assertEquals($r['net_total'], $r['net_consolidated']);
        $this->assertEquals(50000, $r['bs']['assets']['consolidated']);
        $this->assertEquals(0, $r['intercompany_difference']);
        $this->assertTrue($r['balanced_consolidated']);

        $this->get(route('facility.accounting.reports.consolidated'))->assertOk()->assertSee('الاستبعادات البينية');
    }
}

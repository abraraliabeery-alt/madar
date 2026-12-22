<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\FiscalYear;
use App\Models\User;
use App\Services\FiscalYearService;
use App\Services\JournalService;
use App\Services\RealEstateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إعدادات المحاسبة لكل شركة: الإطار المحاسبي (كامل / منشآت صغيرة ومتوسطة) وبداية السنة المالية. */
class AccountingSettingsTest extends TestCase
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
        if (!\Illuminate\Support\Facades\DB::table('cities')->where('is_active', true)->exists()) {
            \Illuminate\Support\Facades\DB::table('cities')->insert(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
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

    // ================================================================= item 6: framework

    private function projectWithLoan(): array
    {
        $svc = app(RealEstateService::class);
        $p = $svc->createProject($this->facility->id, ['code' => 'FW', 'name' => 'مشروع', 'estimated_total_cost' => 1000000]);
        $p = $svc->startConstruction($p, '2026-02-01');
        $svc->createLoan($this->facility->id, ['product_id' => $p->product_id, 'lender' => 'بنك', 'principal' => 500000, 'annual_rate' => 6, 'start_date' => '2026-07-01', 'term_months' => 36]);

        return [$svc, $p];
    }

    public function test_full_ifrs_capitalises_borrowing_costs_by_default(): void
    {
        $this->assertSame('ifrs_full', $this->facility->fresh()->accountingFramework());
        [$svc] = $this->projectWithLoan();
        $r = $svc->accrueInterest($this->facility->id, '2026-07');
        $this->assertEquals(2500, $r['capitalised']);
        $this->assertEquals(2500, $this->balance('1420'));
        $this->assertEquals(0, $this->balance('5670'));
    }

    public function test_ifrs_for_smes_expenses_borrowing_costs(): void
    {
        $this->put(route('facility.accounting.posting-accounts.update'), ['accounting_framework' => 'ifrs_sme'])->assertSessionHasNoErrors();
        $this->assertTrue($this->facility->fresh()->isSmeFramework());

        [$svc, $p] = $this->projectWithLoan();
        $r = $svc->accrueInterest($this->facility->id, '2026-07');
        $this->assertEquals(0, $r['capitalised']);
        $this->assertEquals(2500, $r['expensed']);
        $this->assertEquals(2500, $this->balance('5670'));
        $this->assertEquals(0, $this->balance('1420'));

        try {
            $svc->addCost($p->fresh(), 'borrowing', 1000, '2026-07-31');
            $this->fail('borrowing costs must not be capitalised under IFRS for SMEs');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('المنشآت الصغيرة', $e->getMessage());
        }
    }

    // ================================================================= item 9: fiscal year start

    public function test_bounds_label_and_year_of_for_an_april_year(): void
    {
        $this->facility->update(['fiscal_year_start_month' => 4]);
        $f = $this->facility->id;
        $this->assertSame(['2025-04-01', '2026-03-31'], FiscalYearService::bounds(2025, $f));
        $this->assertSame('2025/2026', FiscalYearService::label(2025, $f));
        $this->assertSame(2025, FiscalYearService::yearOf('2026-03-31', $f));
        $this->assertSame(2026, FiscalYearService::yearOf('2026-04-01', $f));
        // calendar-year companies are unchanged
        $this->assertSame(['2025-01-01', '2025-12-31'], FiscalYearService::bounds(2025));
        $this->assertSame('2025', FiscalYearService::label(2025));
    }

    public function test_closing_a_non_january_year(): void
    {
        $this->facility->update(['fiscal_year_start_month' => 7]);
        $f = $this->facility->id;
        AccountingPeriod::create(['period_name' => 'FY', 'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'period_type' => 'yearly',
            'status' => 'open', 'is_current' => false, 'facility_id' => $f, 'created_by' => $this->user->id]);
        AccountingPeriod::create(['period_name' => 'FY2', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'period_type' => 'yearly',
            'status' => 'open', 'is_current' => true, 'facility_id' => $f, 'created_by' => $this->user->id]);
        $post = fn ($d, $c, $amt, $date) => JournalService::postLines($f, $date, 't', [['account_code' => $d, 'debit' => $amt], ['account_code' => $c, 'credit' => $amt]]);
        $post('1300', '4100', 1000, '2025-08-15');   // FY 2025/26
        $post('1300', '4100', 500, '2026-05-31');    // FY 2025/26
        $post('1300', '4100', 300, '2026-07-01');    // FY 2026/27

        $pl = app(FiscalYearService::class)->profitAndLoss($f, 2025);
        $this->assertEquals(1500, $pl['net_profit']);
        $years = app(FiscalYearService::class)->years($f)->pluck('label', 'year');
        $this->assertSame('2025/2026', $years[2025]);

        $this->post(route('facility.accounting.fiscal-years.close', 2025))->assertSessionHasNoErrors();
        $fy = FiscalYear::where('facility_id', $f)->where('year', 2025)->sole();
        $this->assertSame('closed', $fy->status);
        $this->assertSame('2026-06-30', $fy->end_date->toDateString());
        $this->assertEquals(1500, (float) $fy->net_profit);
        $this->assertSame('2026-06-30', $fy->closingJournal->entry_date->toDateString());
        $this->assertEquals(1500, $this->balance('3200'));
        // the next year's revenue is untouched
        $this->assertEquals(300, $this->balance('4100'));

        // the start month can't move once a year is closed
        $this->put(route('facility.accounting.posting-accounts.update'), ['fiscal_year_start_month' => 1])->assertSessionHasErrors('fiscal_year_start_month');
        $this->assertSame(7, $this->facility->fresh()->fiscalYearStartMonth());
        $this->get(route('facility.accounting.fiscal-years.index'))->assertOk()->assertSee('2025/2026');
    }
}

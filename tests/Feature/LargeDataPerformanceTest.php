<?php

namespace Tests\Feature;

use App\Jobs\GenerateReportRun;
use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\Product;
use App\Models\ReportRun;
use App\Models\User;
use App\Support\Performance\LedgerVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The performance rewrites (SQL aggregates, grouped queries, cached trial balance, background
 * reports) must give exactly the figures the old code gave.
 */
class LargeDataPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $categoryId = DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->user->id, 'facility_category_id' => $categoryId]);
        $this->actingAs($this->user);
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->user->id);
        }
    }

    private function acc(string $code): ChartOfAccount
    {
        return ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->firstOrFail();
    }

    private function postEntry(string $dr, string $cr, float $amount, string $date): void
    {
        AccountingEntry::createDoubleEntry($this->acc($dr)->id, $this->acc($cr)->id, $amount, 'test', $this->facility->id, null, 'manual', null, null, null, $this->user->id, $date);
    }

    private function seedLedger(): void
    {
        foreach ([2025, 2026] as $y) {
            if (!\App\Models\AccountingPeriod::where('facility_id', $this->facility->id)->where('start_date', "$y-01-01")->exists()) {
                \App\Models\AccountingPeriod::create(['period_name' => "FY$y", 'start_date' => "$y-01-01", 'end_date' => "$y-12-31", 'period_type' => 'yearly',
                    'status' => 'open', 'is_current' => $y === 2026, 'facility_id' => $this->facility->id, 'created_by' => $this->user->id]);
            }
        }
        $this->postEntry('1200', '3100', 50000, '2025-01-05');
        $this->postEntry('1200', '4100', 8000, '2025-06-10');
        $this->postEntry('5100', '1200', 3000, '2025-07-01');
        $this->postEntry('1200', '4100', 1200.55, '2026-02-02');
        $this->postEntry('5100', '1200', 450.25, '2026-03-03');
    }

    /** The old per-line loop of ChartOfAccount::getBalanceForPeriod. */
    private function oldBalance(ChartOfAccount $a, string $from, string $to): float
    {
        $b = (float) $a->opening_balance;
        foreach (AccountingEntry::where('account_id', $a->id)->whereBetween('entry_date', [$from, $to])->get() as $e) {
            $same = $e->entry_type === ($a->normal_balance === 'debit' ? 'debit' : 'credit');
            $b += $same ? $e->amount : -$e->amount;
        }

        return round($b, 2);
    }

    public function test_balance_for_period_matches_the_old_loop(): void
    {
        $this->seedLedger();
        foreach (['1200', '3100', '4100', '5100'] as $code) {
            $a = $this->acc($code);
            foreach ([['2025-01-01', '2025-12-31'], ['2025-06-01', '2026-12-31'], ['2024-01-01', '2024-12-31']] as [$from, $to]) {
                $this->assertEqualsWithDelta($this->oldBalance($a, $from, $to), $a->getBalanceForPeriod($from, $to), 0.001, "$code $from..$to");
            }
        }
    }

    public function test_ledger_lines_always_carry_the_company(): void
    {
        $e = AccountingEntry::create(['account_id' => $this->acc('1200')->id, 'account_type' => 'asset', 'entry_type' => 'debit', 'amount' => 5, 'description' => 'x', 'entry_date' => '2026-01-01']);
        $this->assertSame($this->facility->id, (int) $e->facility_id);
    }

    public function test_trial_balance_cache_is_invalidated_by_new_postings(): void
    {
        $this->seedLedger();
        $url = route('facility.accounting.reports.trial-balance', ['start_date' => '2025-01-01', 'end_date' => '2026-12-31']);
        $debit = fn ($res) => round(collect($res->viewData('trialBalance'))->sum('debit_balance'), 2);

        $first = $debit($this->get($url)->assertOk());
        $this->assertEqualsWithDelta(50000 + 8000 + 1200.55 + 3000 + 450.25 - 3000 - 450.25, $first, 0.01);  // bank (1200) + expense (5100)
        $this->assertEqualsWithDelta($first, $debit($this->get($url)), 0.001);  // served from cache

        $before = LedgerVersion::get($this->facility->id);
        $this->postEntry('1200', '4100', 1000, '2026-04-04');
        $this->assertNotSame($before, LedgerVersion::get($this->facility->id));
        $this->assertEqualsWithDelta($first + 1000, $debit($this->get($url)), 0.01);
    }

    public function test_balance_sheet_and_account_page_render_with_correct_figures(): void
    {
        $this->seedLedger();
        $this->get(route('facility.accounting.reports.balance-sheet', ['as_of_date' => '2026-12-31']))
            ->assertOk()->assertSee(number_format(50000 + 8000 - 3000 + 1200.55 - 450.25, 2));

        $bank = $this->acc('1200');
        $res = $this->get(route('facility.accounting.chart-of-accounts.show', $bank))->assertOk();
        $stats = $res->viewData('stats');
        $this->assertSame(5, $stats['total_entries']);
        $this->assertSame(3, $stats['debit_entries']);
        $this->assertEqualsWithDelta(50000 + 8000 + 1200.55, $stats['total_debit'], 0.001);
        $this->assertEqualsWithDelta(3450.25, $stats['total_credit'], 0.001);
        $this->assertCount(5, $res->viewData('recentEntries'));
    }

    public function test_accounting_dashboard_summary_matches_line_by_line_totals(): void
    {
        $this->seedLedger();
        // make FY2026 the one current period, so the summary covers our lines
        \App\Models\AccountingPeriod::where('facility_id', $this->facility->id)->update(['is_current' => false]);
        \App\Models\AccountingPeriod::where('facility_id', $this->facility->id)->where('period_name', 'FY2026')->update(['is_current' => true]);
        $res = $this->get(route('facility.accounting.dashboard'))->assertOk();
        $summary = $res->viewData('financialSummary');
        // the old code: loop over every non-reversed line of the current period
        $period = \App\Models\AccountingPeriod::where('facility_id', $this->facility->id)->where('is_current', true)->first();
        $old = ['total_revenue' => 0, 'total_expenses' => 0, 'total_assets' => 0, 'total_equity' => 0];
        $q = AccountingEntry::where('facility_id', $this->facility->id)->where('is_reversed', false);
        if ($period) {
            $q->whereBetween('entry_date', [$period->start_date, $period->end_date]);
        }
        foreach ($q->get() as $e) {
            match ($e->account_type) {
                'revenue' => $old['total_revenue'] += $e->entry_type === 'credit' ? $e->amount : 0,
                'expense' => $old['total_expenses'] += $e->entry_type === 'debit' ? $e->amount : 0,
                'asset' => $old['total_assets'] += $e->entry_type === 'debit' ? $e->amount : -$e->amount,
                'equity' => $old['total_equity'] += $e->entry_type === 'credit' ? $e->amount : -$e->amount,
                default => null,
            };
        }
        $this->assertNotEquals(0, array_sum(array_map('abs', $old)));
        foreach ($old as $k => $v) {
            $this->assertEqualsWithDelta($v, $summary[$k], 0.001, $k);
        }
        $this->assertSame(10, $res->viewData('stats')['total_entries']);
    }

    public function test_project_financial_report_matches_the_per_project_computation(): void
    {
        $cityId = DB::table('cities')->insertGetId(['name' => 'R', 'slug' => 'r-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $fid = $this->facility->id;
        $projects = [];
        foreach ([1, 2] as $n) {
            $p = new Product();
            $p->forceFill(['facility_id' => $fid, 'owner_user_id' => $this->user->id, 'city_id' => $cityId, 'is_active' => true])->save();
            $projects[] = $p;
        }
        [$a, $b] = $projects;
        $cert = fn ($pid, $party, $kind, $status, $num, array $x) => DB::table('payment_certificates')->insert(array_merge([
            'facility_id' => $fid, 'product_id' => $pid, 'party' => $party, 'kind' => $kind, 'status' => $status, 'number' => $num, 'created_at' => now(), 'updated_at' => now(),
        ], $x));
        $cert($a->id, 'client', 'progress', 'approved', 1, ['gross_to_date' => 100000, 'gross_this' => 100000, 'retention_amount' => 10000, 'net_amount' => 90000, 'cumulative_percent' => 20]);
        $cert($a->id, 'client', 'progress', 'approved', 2, ['gross_to_date' => 250000, 'gross_this' => 150000, 'retention_amount' => 15000, 'net_amount' => 135000, 'cumulative_percent' => 50]);
        $cert($a->id, 'client', 'progress', 'draft', 3, ['gross_to_date' => 400000, 'gross_this' => 150000, 'retention_amount' => 15000, 'net_amount' => 1, 'cumulative_percent' => 80]);
        $cert($a->id, 'client', 'retention_release', 'approved', 4, ['net_amount' => 5000]);
        $cert($a->id, 'subcontractor', 'progress', 'approved', 5, ['gross_this' => 30000]);
        $cert($b->id, 'subcontractor', 'progress', 'approved', 1, ['gross_this' => 7000]);
        DB::table('boq_items')->insert([
            ['facility_id' => $fid, 'product_id' => $b->id, 'variation_order_id' => null, 'quantity' => 10, 'unit_rate' => 1234.57, 'created_at' => now(), 'updated_at' => now()],
            ['facility_id' => $fid, 'product_id' => $b->id, 'variation_order_id' => null, 'quantity' => 3, 'unit_rate' => 100, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('variation_orders')->insert([
            ['facility_id' => $fid, 'product_id' => $b->id, 'number' => 1, 'status' => 'approved', 'amount' => 2500, 'created_at' => now(), 'updated_at' => now()],
            ['facility_id' => $fid, 'product_id' => $b->id, 'number' => 2, 'status' => 'draft', 'amount' => 999, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('purchase_orders')->insert([
            ['facility_id' => $fid, 'product_id' => $a->id, 'reference' => 'PO-1-' . uniqid(), 'status' => 'approved', 'subtotal' => 12000, 'created_at' => now(), 'updated_at' => now()],
            ['facility_id' => $fid, 'product_id' => $a->id, 'reference' => 'PO-2-' . uniqid(), 'status' => 'cancelled', 'subtotal' => 99999, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('subcontracts')->insert(['facility_id' => $fid, 'product_id' => $a->id, 'value' => 80000, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $emp = DB::table('employees')->insertGetId(['facility_id' => $fid, 'basic_salary' => 6000, 'housing_allowance' => 1500, 'transport_allowance' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['2026-01-01' => 'present', '2026-01-02' => 'present', '2026-01-03' => 'absent'] as $d => $st) {
            DB::table('employee_attendances')->insert(['employee_id' => $emp, 'facility_id' => $fid, 'product_id' => $a->id, 'date' => $d, 'status' => $st, 'created_at' => now(), 'updated_at' => now()]);
        }

        $rows = collect($this->get(route('facility.projects.financial'))->assertOk()->viewData('rows'))->keyBy(fn ($r) => $r['project']->id);
        $daily = \App\Models\Employee::find($emp)->daily_cost;

        $ra = $rows[$a->id];
        $this->assertEqualsWithDelta(250000, $ra['certified'], 0.001);
        $this->assertEqualsWithDelta(50, $ra['percent'], 0.001);
        $this->assertEqualsWithDelta(25000, $ra['held'], 0.001);
        $this->assertEqualsWithDelta(5000, $ra['released'], 0.001);
        $this->assertEqualsWithDelta(12000 + 30000 + 2 * $daily, $ra['cost'], 0.001);
        $this->assertEqualsWithDelta(0 - (12000 + 30000 + 2 * $daily + (80000 - 30000)), $ra['margin'], 0.001);

        $rb = $rows[$b->id];
        $this->assertEqualsWithDelta(12345.70 + 300 + 2500, $rb['contract_value'], 0.001);
        $this->assertEqualsWithDelta(7000, $rb['cost'], 0.001);
        $this->assertEqualsWithDelta(0, $rb['certified'], 0.001);
    }

    public function test_long_period_ledger_goes_to_background_and_csv_is_correct(): void
    {
        Storage::fake('local');
        $this->seedLedger();
        config(['performance.on_screen_ledger_lines' => 3]);

        $this->get(route('facility.accounting.reports.account-details', ['start_date' => '2025-01-01', 'end_date' => '2026-12-31']))
            ->assertRedirect(route('facility.accounting.reports.runs.index', ['report' => 'general_ledger', 'from' => '2025-01-01', 'to' => '2026-12-31']));

        // queue is sync in tests: the job runs at once
        $this->post(route('facility.accounting.reports.runs.store'), ['report' => 'general_ledger', 'from' => '2025-06-01', 'to' => '2026-12-31', 'account_id' => $this->acc('1200')->id])
            ->assertRedirect(route('facility.accounting.reports.runs.index'));
        $run = ReportRun::where('facility_id', $this->facility->id)->latest('id')->firstOrFail();
        $this->assertSame('done', $run->status, (string) $run->error);
        $this->assertSame(4, $run->row_count);  // bank lines from 2025-06-01: 8000, -3000, 1200.55, -450.25

        $csv = array_map('str_getcsv', array_values(array_filter(explode("\n", substr(Storage::disk('local')->get($run->file_path), 3)))));
        $this->assertSame('50000.00', end($csv[1]));                       // opening: capital posted before the period
        $this->assertSame(number_format(50000 + 8000 - 3000 + 1200.55 - 450.25, 2, '.', ''), end($csv[5]));  // running balance after the last line

        $tb = ReportRun::create(['facility_id' => $this->facility->id, 'user_id' => $this->user->id, 'report' => 'trial_balance', 'params' => ['to' => '2026-12-31'], 'status' => 'queued']);
        (new GenerateReportRun($tb->id))->handle();
        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", substr(Storage::disk('local')->get($tb->fresh()->file_path), 3)))));
        $dr = array_sum(array_map(fn ($r) => (float) $r[3], array_slice($rows, 1)));
        $cr = array_sum(array_map(fn ($r) => (float) $r[4], array_slice($rows, 1)));
        $this->assertEqualsWithDelta($dr, $cr, 0.001);

        $this->get(route('facility.accounting.reports.runs.download', $run->id))->assertOk();
        $this->get(route('facility.accounting.reports.runs.index'))->assertOk()->assertSee(route('facility.accounting.reports.runs.download', $run->id), false);
    }

    public function test_reports_of_another_company_cannot_be_downloaded(): void
    {
        Storage::fake('local');
        $other = $this->makeFacilityUser();
        $otherFacility = $other->facilities()->first();
        Storage::disk('local')->put('reports/x.csv', 'secret');
        $run = ReportRun::create(['facility_id' => $otherFacility->id, 'report' => 'invoices', 'status' => 'done', 'file_path' => 'reports/x.csv']);

        $this->get(route('facility.accounting.reports.runs.download', $run->id))->assertNotFound();
    }
}

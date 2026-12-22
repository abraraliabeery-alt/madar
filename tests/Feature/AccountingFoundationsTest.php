<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\FiscalYearService;
use App\Services\FixedAssetService;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** رأس القيد وتوازنه، القيد اليدوي متعدد الأسطر، الإقفال السنوي، وسجل الأصول الثابتة. */
class AccountingFoundationsTest extends TestCase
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
        $a = $this->acc($code);
        $net = (float) AccountingEntry::where('account_id', $a->id)->selectRaw("COALESCE(SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END),0) n")->value('n');

        return round($a->normal_balance === 'credit' ? -$net : $net, 2);
    }

    public function test_double_entry_gets_a_numbered_balanced_header(): void
    {
        $entries = AccountingEntry::createDoubleEntry($this->acc('1100')->id, $this->acc('3100')->id, 5000, 'رأس مال', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-03-10');
        $journal = JournalEntry::findOrFail($entries[0]->journal_entry_id);
        $this->assertSame($journal->id, $entries[1]->journal_entry_id);
        $this->assertSame('JV-2026-000001', $journal->number);
        $this->assertEquals(5000, (float) $journal->total_debit);
        $this->assertEquals(5000, (float) $journal->total_credit);

        AccountingEntry::createDoubleEntry($this->acc('5100')->id, $this->acc('1100')->id, 300, 'مصروف', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-03-11');
        $this->assertSame('JV-2026-000002', JournalEntry::where('facility_id', $this->facility->id)->orderByDesc('id')->value('number'));
    }

    public function test_unbalanced_posting_is_refused_and_rolled_back(): void
    {
        $before = AccountingEntry::count();
        try {
            JournalService::batch(function () {
                AccountingEntry::postToAccount('1100', 'debit', 100, 'سطر يتيم', $this->facility->id, 'test', 1);
                AccountingEntry::postToAccount('3100', 'credit', 90, 'سطر يتيم', $this->facility->id, 'test', 1);
            });
            $this->fail('Unbalanced journal was accepted');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('غير متوازن', $e->getMessage());
        }
        $this->assertSame($before, AccountingEntry::count());
        $this->assertSame(0, JournalEntry::where('facility_id', $this->facility->id)->whereNotNull('number')->count());
    }

    public function test_multi_line_manual_journal_draft_post_and_reverse(): void
    {
        $lines = [
            ['account_id' => $this->acc('5100')->id, 'debit' => 700],
            ['account_id' => $this->acc('5200')->id, 'debit' => 300],
            ['account_id' => $this->acc('1140')->id, 'debit' => 150],
            ['account_id' => $this->acc('1200')->id, 'credit' => 1150],
        ];
        // An unbalanced journal can be saved as draft but is refused on posting
        $this->post(route('facility.accounting.journals.store'), [
            'entry_date' => '2026-04-01', 'description' => 'غير متوازن', 'action' => 'post',
            'lines' => [['account_id' => $this->acc('5100')->id, 'debit' => 100], ['account_id' => $this->acc('1200')->id, 'credit' => 90]],
        ])->assertSessionHas('error');
        $this->assertSame(0, AccountingEntry::where('facility_id', $this->facility->id)->where('reference_type', 'manual')->count());

        $this->post(route('facility.accounting.journals.store'), [
            'entry_date' => '2026-04-01', 'description' => 'مصروفات مشتركة', 'action' => 'draft', 'lines' => $lines,
        ])->assertRedirect();
        $draft = JournalEntry::where('facility_id', $this->facility->id)->where('status', 'draft')->firstOrFail();
        $this->assertNull($draft->number);
        $this->assertSame(0, AccountingEntry::where('journal_entry_id', $draft->id)->count());

        $this->post(route('facility.accounting.journals.post', $draft))->assertSessionHas('success');
        $draft->refresh();
        $this->assertSame('posted', $draft->status);
        $this->assertNotNull($draft->number);
        $this->assertSame(4, AccountingEntry::where('journal_entry_id', $draft->id)->count());
        $this->assertEquals(1150, (float) $draft->total_credit);
        $this->assertEquals(-1150, $this->balance('1200'));

        $this->get(route('facility.accounting.journals.show', $draft))->assertOk()->assertSee($draft->number);
        $this->get(route('facility.accounting.journals.index'))->assertOk();

        $this->post(route('facility.accounting.journals.reverse', $draft), ['reason' => 'خطأ'])->assertRedirect();
        $this->assertSame('reversed', $draft->fresh()->status);
        $this->assertEquals(0, $this->balance('1200'));
        $this->assertEquals(0, $this->balance('5100'));
    }

    public function test_lines_outside_a_journal_get_a_header_and_integrity_report_flags_imbalance(): void
    {
        $e = AccountingEntry::postToAccount('1100', 'debit', 50, 'قيد قديم', $this->facility->id, 'legacy', 9);
        $this->assertNotNull($e->journal_entry_id);
        $report = JournalService::integrity($this->facility->id);
        $this->assertCount(1, $report['unbalanced']);
        $this->assertEquals(50, $report['unbalanced'][0]->difference);
        $this->get(route('facility.accounting.journals.integrity'))->assertOk()->assertSee('50.00');

        AccountingEntry::postToAccount('3100', 'credit', 50, 'قيد قديم', $this->facility->id, 'legacy', 9);
        $this->assertCount(0, JournalService::integrity($this->facility->id)['unbalanced']);
    }

    public function test_year_end_close_moves_profit_to_retained_earnings_and_locks_the_year(): void
    {
        $svc = app(FiscalYearService::class);
        AccountingEntry::createDoubleEntry($this->acc('1200')->id, $this->acc('4100')->id, 10000, 'مبيعات', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-05-10');
        AccountingEntry::createDoubleEntry($this->acc('5100')->id, $this->acc('1200')->id, 4000, 'مصروفات', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-06-10');

        $fy = $svc->close($this->facility->id, 2026);
        $this->assertSame('closed', $fy->status);
        $this->assertEquals(6000, (float) $fy->net_profit);
        $this->assertEquals(0, $this->balance('4100'));
        $this->assertEquals(0, $this->balance('5100'));
        $this->assertEquals(0, $this->balance('3300'));
        $this->assertEquals(6000, $this->balance('3200'));
        $this->assertTrue(JournalEntry::findOrFail($fy->closing_journal_id)->isBalanced());
        $this->assertSame(0, AccountingPeriod::where('facility_id', $this->facility->id)->whereYear('start_date', 2026)->where('status', '!=', 'locked')->count());

        // The income statement for the closed year still shows the year's result
        $this->get(route('facility.accounting.reports.income-statement', ['start_date' => '2026-01-01', 'end_date' => '2026-12-31']))
            ->assertOk()->assertSee('10,000.00');

        // Locked: no more postings into 2026
        $this->expectException(\DomainException::class);
        try {
            AccountingEntry::createDoubleEntry($this->acc('5100')->id, $this->acc('1200')->id, 1, 'متأخر', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-07-01');
        } finally {
            // Reopen restores everything
            $svc->reopen($this->facility->id, 2026);
            $this->assertEquals(10000, $this->balance('4100'));
            $this->assertEquals(0, $this->balance('3200'));
            $this->assertSame(0, AccountingPeriod::where('facility_id', $this->facility->id)->where('status', 'locked')->count());
        }
    }

    public function test_balance_sheet_shows_retained_earnings_and_current_year_profit(): void
    {
        AccountingEntry::createDoubleEntry($this->acc('1200')->id, $this->acc('3100')->id, 50000, 'رأس مال', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-02-01');
        AccountingEntry::createDoubleEntry($this->acc('1200')->id, $this->acc('4100')->id, 8000, 'مبيعات', $this->facility->id, null, 'manual', null, null, null, $this->user->id, '2026-02-02');
        $this->get(route('facility.accounting.reports.balance-sheet', ['as_of_date' => '2026-12-31']))
            ->assertOk()->assertSee('صافي ربح (خسارة) العام الحالي')->assertSee('58,000.00');
    }

    public function test_opening_balances_post_one_balanced_journal(): void
    {
        $journal = app(FiscalYearService::class)->postOpeningBalances($this->facility->id, '2026-01-01', [
            ['account_id' => $this->acc('1200')->id, 'debit' => 120000],
            ['account_id' => $this->acc('2100')->id, 'credit' => 20000],
            ['account_id' => $this->acc('3100')->id, 'credit' => 90000],
        ]);
        $this->assertTrue($journal->isBalanced());
        $this->assertSame('opening', $journal->source);
        $this->assertEquals(10000, $this->balance('3900'));
    }

    public function test_fixed_asset_register_depreciation_and_disposal(): void
    {
        $svc = app(FixedAssetService::class);
        $categories = $svc->ensureCategories($this->facility->id);
        $veh = $categories->firstWhere('code', 'VEH');
        $asset = $svc->register($this->facility->id, [
            'name' => 'شاحنة نقل', 'asset_category_id' => $veh->id, 'acquisition_date' => '2026-01-01',
            'cost' => 120000, 'residual_value' => 0, 'useful_life_months' => 60, 'funding_account' => '1200',
        ]);
        $this->assertStringStartsWith('FA-2026-', $asset->asset_number);
        $this->assertEquals(120000, $this->balance('1540'));
        $this->assertEquals(-120000, $this->balance('1200'));

        // Three months at 2,000 each; a second run for the same months posts nothing
        $journals = $svc->runDepreciation($this->facility->id, '2026-03');
        $this->assertCount(3, $journals);
        $this->assertSame([], $svc->runDepreciation($this->facility->id, '2026-03'));
        $asset->refresh();
        $this->assertEquals(6000, (float) $asset->accumulated_depreciation);
        $this->assertEquals(6000, $this->balance('5750'));
        $this->assertEquals(6000, $this->balance('1590'));   // contra-asset, credit balance
        $this->assertTrue($journals[0]->isBalanced());

        // Sold on 15 May for 110,000: April depreciation is brought up first (accumulated 8,000, NBV 112,000) → loss 2,000
        $asset = $svc->dispose($asset, '2026-05-15', 110000, '1200');
        $this->assertSame('disposed', $asset->status);
        $this->assertEquals(-2000, (float) $asset->disposal_gain_loss);
        $this->assertEquals(0, $this->balance('1540'));
        $this->assertEquals(0, $this->balance('1590'));
        $this->assertEquals(2000, $this->balance('5910'));

        $this->get(route('facility.accounting.fixed-assets.index'))->assertOk()->assertSee($asset->asset_number);
        $this->get(route('facility.accounting.fixed-assets.show', $asset))->assertOk();
    }

    public function test_declining_balance_depreciation_never_goes_below_residual(): void
    {
        $svc = app(FixedAssetService::class);
        $it = $svc->ensureCategories($this->facility->id)->firstWhere('code', 'IT');
        $asset = $svc->register($this->facility->id, [
            'name' => 'خادم', 'asset_category_id' => $it->id, 'acquisition_date' => '2026-01-01', 'cost' => 12000, 'residual_value' => 1200,
            'useful_life_months' => 12, 'method' => 'declining_balance', 'funding_account' => 'none',
        ]);
        $svc->runDepreciation($this->facility->id, '2026-12');
        $asset->refresh();
        $this->assertEquals(10800, (float) $asset->accumulated_depreciation);
        $this->assertSame('fully_depreciated', $asset->status);
        $first = $asset->depreciations()->orderBy('period')->first();
        $this->assertEquals(2000, (float) $first->amount);   // 12,000 × 200% / 12
    }
}

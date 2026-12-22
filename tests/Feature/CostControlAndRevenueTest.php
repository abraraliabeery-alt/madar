<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\CostCenter;
use App\Models\Facility;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\User;
use App\Services\CashFlowForecastService;
use App\Services\ConsolidationService;
use App\Services\ContractingService;
use App\Services\ContractService;
use App\Services\CostCenterService;
use App\Services\ProjectCostService;
use App\Services\RevenueRecognitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الميزانية التقديرية للبنود، المخطط مقابل الفعلي، الاعتراف بالإيراد، مراكز التكلفة، التدفق النقدي، والتوحيد. */
class CostControlAndRevenueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private Product $project;
    private BoqItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $categoryId = DB::table('facility_categories')->insertGetId([
            'name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['facility_category_id' => $categoryId, 'owner_user_id' => $this->user->id]);
        $this->actingAs($this->user);
        (new \ReflectionProperty(\App\Support\ContractingLedger::class, 'isContractor'))->setValue(null, []);
        CostCenterService::flush();
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->user->id);
        }
        \App\Support\ContractingLedger::ensureAll($this->facility->id);

        $this->project = $this->makeProject($this->facility, 'برج الاختبار');
        $this->item = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 100, 'unit_rate' => 1000, 'sort' => 1]);
        $this->item->translations()->create(['locale' => 'ar', 'description' => 'خرسانة']);
    }

    private function makeProject(Facility $facility, string $title): Product
    {
        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = new Product();
        $p->forceFill(['facility_id' => $facility->id, 'owner_user_id' => $this->user->id, 'city_id' => $cityId, 'is_active' => true]);
        $p->save();
        DB::table('product_translations')->insert(['product_id' => $p->id, 'locale' => 'ar', 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    private function balance(string $code, ?int $facilityId = null): float
    {
        $account = ChartOfAccount::where('facility_id', $facilityId ?? $this->facility->id)->where('account_code', $code)->first();
        if (!$account) {
            return 0.0;
        }
        $e = AccountingEntry::where('account_id', $account->id);
        $dr = (float) (clone $e)->where('entry_type', 'debit')->sum('amount');
        $cr = (float) (clone $e)->where('entry_type', 'credit')->sum('amount');

        return round($account->normal_balance === 'debit' ? $dr - $cr : $cr - $dr, 2);
    }

    private function makeContract(): Contract
    {
        return app(ContractService::class)->createContract([
            'contract_type' => 'execution', 'product_id' => $this->project->id, 'facility_id' => $this->facility->id,
            'owner_id' => $this->user->id, 'client_name' => 'أمانة', 'created_by' => $this->user->id, 'status' => 'active',
            'start_date' => today()->toDateString(), 'end_date' => today()->addMonths(5)->toDateString(), 'total_amount' => 100000, 'deposit_amount' => 0,
            'is_active' => 1, 'is_verified' => 0, 'total_installments' => 1, 'paid_installments' => 0, 'late_fee_rate' => 0,
            'late_fee_amount' => 0, 'early_payment_discount' => 0,
        ]);
    }

    public function test_budget_versus_actual_per_boq_line(): void
    {
        $costs = app(ProjectCostService::class);
        $this->post(route('facility.projects.budgets.save', $this->project), [
            'mode' => 'unit', 'budget' => [$this->item->id => ['materials' => 500, 'labour' => 200]],
        ])->assertSessionHas('success');
        $this->assertEquals(70000, app(ProjectCostService::class)->report($this->project)['totals']['bac']);

        // 40 m3 measured in a certificate → 40% of the line done → 28,000 earned at budget rates
        app(ContractingService::class)->createClientCertificate($this->project, null, [$this->item->id => 40], 0, null, null);

        // A direct cost on the line paid from the cash box posts Dr materials / Cr cash on the project's cost centre
        $this->post(route('facility.projects.costs.store', $this->project), [
            'kind' => 'direct', 'cost_type' => 'materials', 'boq_item_id' => $this->item->id, 'entry_date' => today()->toDateString(),
            'amount' => 30000, 'description' => 'حديد وخرسانة', 'paid_from' => '1100',
        ])->assertSessionHas('success');
        $this->assertEquals(30000, $this->balance('5200'));
        $center = CostCenter::where('product_id', $this->project->id)->firstOrFail();
        $this->assertSame(2, AccountingEntry::where('reference_type', 'project_cost_entry')->where('cost_center_id', $center->id)->count());

        $row = $costs->report($this->project)['rows']->first();
        $this->assertEquals(40.0, $row['progress']);
        $this->assertEquals(28000, $row['ev']);
        $this->assertEquals(30000, $row['ac']);
        $this->assertEquals(-2000, $row['variance']);
        $this->assertTrue($row['over']);
        $this->assertEquals(72000, $row['eac']);                    // 30,000 spent + 42,000 of work left at budget rates
        $this->assertEquals(28000, $row['margin']);

        // A cost on the whole project is unallocated until it is assigned to a line; allocating never doubles it
        $costs->record($this->project, ['kind' => 'direct', 'cost_type' => 'other', 'amount' => 5000, 'description' => 'حراسة الموقع']);
        $t = $costs->report($this->project)['totals'];
        $this->assertEquals(35000, $t['ac']);
        $this->assertEquals(5000, $t['unallocated_total']);
        $costs->record($this->project, ['kind' => 'allocation', 'cost_type' => 'other', 'boq_item_id' => $this->item->id, 'amount' => 3000, 'description' => 'توزيع']);
        $t = $costs->report($this->project)['totals'];
        $this->assertEquals(35000, $t['ac']);
        $this->assertEquals(2000, $t['unallocated']['other']);
        $this->assertEquals(33000, $costs->report($this->project)['rows']->first()['ac']);

        // Allocating more than what is unallocated is refused
        $this->post(route('facility.projects.costs.store', $this->project), [
            'kind' => 'allocation', 'cost_type' => 'other', 'boq_item_id' => $this->item->id, 'entry_date' => today()->toDateString(),
            'amount' => 2500, 'description' => 'زيادة',
        ])->assertSessionHas('error');
        $this->assertSame(0, ProjectCostEntry::where('amount', 2500)->count());

        // Deleting a posted cost reverses its entries
        $entry = ProjectCostEntry::where('amount', 30000)->firstOrFail();
        $this->delete(route('facility.projects.costs.destroy', [$this->project, $entry]))->assertSessionHas('success');
        $this->assertEquals(0, $this->balance('5200'));

        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'costs']))->assertOk()->assertSee('المخطط مقابل الفعلي لكل بند');
    }

    public function test_purchase_lines_and_subcontracts_land_on_their_boq_line(): void
    {
        $po = \App\Models\PurchaseOrder::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'reference' => 'PO-T1', 'status' => 'sent',
            'subtotal' => 8000, 'tax_rate' => 15, 'tax_amount' => 1200, 'total' => 9200]);
        $line = \App\Models\PurchaseOrderItem::create(['purchase_order_id' => $po->id, 'description' => 'أسمنت', 'quantity' => 100, 'unit_price' => 80, 'total' => 8000]);
        $this->post(route('facility.projects.costs.tag-purchases', $this->project), ['lines' => [$line->id => $this->item->id]])->assertSessionHas('success');
        $this->assertEquals(8000, app(ProjectCostService::class)->report($this->project)['rows']->first()['actual']['materials']);

        $this->post(route('facility.projects.subcontracts.store', $this->project), [
            'subcontractor_name' => 'مؤسسة الكهرباء', 'scope' => 'كهرباء', 'value' => 20000, 'retention_rate' => 10, 'boq_item_id' => $this->item->id,
        ])->assertSessionHas('success');
        $sub = \App\Models\Subcontract::where('product_id', $this->project->id)->firstOrFail();
        $svc = app(ContractingService::class);
        $svc->approve($svc->createSubcontractCertificate($sub, 50, null, null));
        $row = app(ProjectCostService::class)->report($this->project)['rows']->first();
        $this->assertEquals(10000, $row['actual']['subcontract']);
        $this->assertEquals(18000, $row['ac']);
    }

    public function test_revenue_by_percentage_of_completion_and_loss_provision(): void
    {
        $contract = $this->makeContract();
        $costs = app(ProjectCostService::class);
        $rr = app(RevenueRecognitionService::class);
        $costs->saveBudgets($this->project, [$this->item->id => ['materials' => 80000]]);

        // Certified 40% and billed 40,000; spent 36,000 of a 80,000 budget
        $svc = app(ContractingService::class);
        $svc->approve($svc->createClientCertificate($this->project, $contract, [$this->item->id => 40], 0, null, null));
        $costs->record($this->project, ['kind' => 'direct', 'cost_type' => 'materials', 'boq_item_id' => $this->item->id, 'amount' => 36000, 'description' => 'مواد', 'paid_from' => '2100']);
        $billedRevenue = $this->balance('4300');
        $this->assertEquals(40000, $rr->billedToDate($this->project));

        // The survey method measures by certified work instead (40%)
        $this->assertEquals(40, $rr->compute($this->project, null, 'survey')['percent']);
        // EAC = 36,000 + (80,000 − 32,000) = 84,000 → 42.857% → earned 42,857.14 → 2,857.14 unbilled work
        $run = $rr->post($this->project);
        $this->assertSame('cost', $run->method);
        $this->assertEquals(84000, (float) $run->estimated_cost);
        $this->assertEquals(42857.14, (float) $run->earned_to_date);
        $this->assertEquals(2857.14, $this->balance('1320'));
        $this->assertEquals(round($billedRevenue + 2857.14, 2), $this->balance('4300'));
        $this->assertEquals(0, (float) $run->loss_provision);

        // Costs blow past the contract: the next run replaces the position and provides the whole expected loss
        $costs->record($this->project, ['kind' => 'direct', 'cost_type' => 'materials', 'boq_item_id' => $this->item->id, 'amount' => 54000, 'description' => 'مواد إضافية', 'paid_from' => '2100']);
        // EAC = 90,000 + 48,000 = 138,000 → 65.217% → earned 65,217.39; loss 38,000 − (90,000 − 65,217.39) = 13,217.39
        $run2 = $rr->post($this->project);
        $this->assertSame('superseded', $run->fresh()->status);
        $this->assertEquals(138000, (float) $run2->estimated_cost);
        $this->assertEquals(65217.39, (float) $run2->earned_to_date);
        $this->assertEquals(25217.39, $this->balance('1320'));       // only the latest position stays in the books
        $this->assertEquals(13217.39, (float) $run2->loss_provision);
        $this->assertEquals(13217.39, $this->balance('2150'));
        // Revenue in the books = earned; total result = earned − cost − provision = the whole expected loss
        $this->assertEquals(65217.39, $this->balance('4300'));
        $this->assertEquals(-38000.0, round($this->balance('4300') - $this->balance('5200') - $this->balance('5700'), 2));

        // Every recognition entry carries the project's cost centre
        $center = CostCenter::where('product_id', $this->project->id)->firstOrFail();
        $this->assertSame(0, AccountingEntry::where('reference_type', 'revenue_recognition')->where(fn ($q) => $q->whereNull('cost_center_id')->orWhere('cost_center_id', '!=', $center->id))->count());

        $this->get(route('facility.accounting.revenue-recognition.index'))->assertOk()->assertSee('برج الاختبار');
    }

    public function test_profit_and_loss_by_cost_center_and_branch(): void
    {
        $contract = $this->makeContract();
        $svc = app(ContractingService::class);
        $svc->approve($svc->createClientCertificate($this->project, $contract, [$this->item->id => 10], 0, null, null));
        app(ProjectCostService::class)->record($this->project, ['kind' => 'direct', 'cost_type' => 'equipment', 'amount' => 4000, 'description' => 'رافعة', 'paid_from' => '1200']);

        // A head-office department in a branch, charged with a manual entry
        $this->post(route('facility.accounting.cost-centers.branches.store'), ['name' => 'فرع الرياض'])->assertSessionHas('success');
        $branch = \App\Models\Branch::where('facility_id', $this->facility->id)->firstOrFail();
        $this->post(route('facility.accounting.cost-centers.store'), ['name' => 'الإدارة العامة', 'branch_id' => $branch->id])->assertSessionHas('success');
        $dept = CostCenter::where('facility_id', $this->facility->id)->where('type', 'department')->firstOrFail();
        $period = \App\Models\AccountingPeriod::where('facility_id', $this->facility->id)->where('status', 'open')
            ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->first();
        if (!$period) {
            $period = \App\Models\AccountingPeriod::create(['facility_id' => $this->facility->id, 'period_name' => 'FY', 'period_type' => 'yearly', 'start_date' => today()->startOfYear(), 'end_date' => today()->endOfYear(), 'status' => 'open', 'is_current' => true, 'created_by' => $this->user->id]);
        }
        $rent = ChartOfAccount::ensure($this->facility->id, '5610', 'إيجار المكتب', 'Office rent', 'expense', 'administrative_expense', 'debit');
        $cash = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->first();
        $this->post(route('facility.accounting.entries.store'), [
            'debit_account_id' => $rent->id, 'credit_account_id' => $cash->id, 'amount' => 2500, 'description' => 'إيجار',
            'period_id' => $period->id, 'entry_date' => today()->toDateString(), 'cost_center_id' => $dept->id,
        ])->assertSessionHas('success');

        $report = app(CostCenterService::class)->profitAndLoss($this->facility->id, today()->startOfYear()->toDateString(), today()->toDateString());
        $projectRow = $report['rows']->first(fn ($r) => $r['center']?->product_id === $this->project->id);
        $this->assertEquals(10000, $projectRow['revenue']);
        $this->assertEquals(4000, $projectRow['direct_cost']);
        $deptRow = $report['rows']->first(fn ($r) => $r['center']?->id === $dept->id);
        $this->assertEquals(2500, $deptRow['expenses']);
        $this->assertEquals(-2500, $report['by_branch'][$branch->id]['net']);

        $this->get(route('facility.accounting.cost-centers.index'))->assertOk()->assertSee('الإدارة العامة');
    }

    public function test_cash_flow_forecast_and_consolidated_reports(): void
    {
        $contract = $this->makeContract();
        app(ProjectCostService::class)->saveBudgets($this->project, [$this->item->id => ['materials' => 60000]]);
        $svc = app(ContractingService::class);
        $svc->approve($svc->createClientCertificate($this->project, $contract, [$this->item->id => 20], 10, null, null));

        $f = app(CashFlowForecastService::class)->forecast($this->facility->id, 6, 1);
        $this->assertCount(6, $f['months']);
        // The approved certificate's invoice (18,000 + VAT) is collected; the other 80,000 comes in over the remaining months
        $this->assertEquals(20700, array_sum($f['table']['in_receivables']));
        $this->assertGreaterThan(0, array_sum($f['table']['in_projects']));
        $this->assertLessThan(0, array_sum($f['table']['out_project_costs']));
        $last = end($f['summary']);
        $this->assertEquals(round($f['opening'] + collect($f['summary'])->sum('net'), 2), $last['closing']);
        $this->get(route('facility.accounting.reports.cash-forecast'))->assertOk();

        // A second company of the same owner
        $second = Facility::create(['name' => 'شركة ثانية', 'slug' => 'second-' . uniqid(), 'is_active' => true, 'owner_user_id' => $this->user->id]);
        if (!ChartOfAccount::where('facility_id', $second->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($second->id, $this->user->id);
        }
        AccountingEntry::postToAccount('1100', 'debit', 7000, 'رأس مال', $second->id);
        AccountingEntry::postToAccount('4100', 'credit', 7000, 'إيراد', $second->id);

        $companies = app(ConsolidationService::class)->companies($this->user);
        $this->assertCount(2, $companies);
        $r = app(ConsolidationService::class)->report($companies, today()->startOfYear()->toDateString(), today()->toDateString());
        $this->assertEquals(7000, $r['pl']['revenue']['by'][$second->id]);
        $this->assertEquals(20000 + 7000, $r['pl']['revenue']['total']);
        $this->assertTrue($r['balanced']);
        $this->get(route('facility.accounting.reports.consolidated'))->assertOk()->assertSee('شركة ثانية');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\DailyReport;
use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\Facility;
use App\Models\InspectionTemplate;
use App\Models\InventoryMovement;
use App\Models\Ncr;
use App\Models\PettyCashFund;
use App\Models\PettyCashTransaction;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\SafetyIncident;
use App\Models\StockCount;
use App\Models\Subcontract;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CostCenterService;
use App\Services\ProjectCostService;
use App\Services\SiteOperationsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** التقرير اليومي، المعدات، العهدة النقدية، الجودة والسلامة، والمستودعات — وكلها مربوطة بتكلفة المشروع. */
class SiteOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private Product $project;
    private BoqItem $item;
    private Equipment $excavator;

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

        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->project = new Product();
        $this->project->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->user->id, 'city_id' => $cityId, 'is_active' => true]);
        $this->project->save();
        DB::table('product_translations')->insert(['product_id' => $this->project->id, 'locale' => 'ar', 'title' => 'فيلا الموقع', 'created_at' => now(), 'updated_at' => now()]);

        $this->item = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 100, 'unit_rate' => 1000, 'sort' => 1]);
        $this->item->translations()->create(['locale' => 'ar', 'description' => 'خرسانة']);

        $this->post(route('facility.equipment.store'), [
            'name' => 'حفار كاتربيلر', 'code' => 'EQ-01', 'category' => 'excavator', 'ownership' => 'owned', 'hourly_rate' => 200, 'meter_hours' => 1000, 'service_interval_hours' => 250,
        ])->assertSessionHasNoErrors();
        $this->excavator = Equipment::where('facility_id', $this->facility->id)->firstOrFail();
    }

    private function balance(string $code): float
    {
        $account = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->first();
        if (!$account) {
            return 0.0;
        }
        $e = AccountingEntry::where('account_id', $account->id);
        $dr = (float) (clone $e)->where('entry_type', 'debit')->sum('amount');
        $cr = (float) (clone $e)->where('entry_type', 'credit')->sum('amount');

        return round($dr - $cr, 2);
    }

    public function test_daily_report_costs_hired_labour_and_equipment_on_approval(): void
    {
        $sub = Subcontract::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'value' => 50000, 'retention_rate' => 5, 'status' => 'active']);
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => today()->toDateString()])->assertRedirect();
        $report = DailyReport::where('product_id', $this->project->id)->firstOrFail();
        // A second report for the same day opens the existing one
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => today()->toDateString()]);
        $this->assertSame(1, DailyReport::where('product_id', $this->project->id)->count());

        $this->put(route('facility.projects.site.daily.update', [$this->project, $report]), [
            'weather' => 'hot', 'temperature' => 44, 'work_hours' => 9, 'work_done' => 'صب قواعد', 'obstacles' => 'تأخر توريد الخرسانة',
            'labour' => [
                ['trade' => 'labourer', 'workers' => 4, 'daily_rate' => 120, 'boq_item_id' => $this->item->id],
                ['trade' => 'steel_fixer', 'workers' => 3, 'subcontract_id' => $sub->id, 'daily_rate' => 999],
                ['trade' => 'mason', 'workers' => ''],
            ],
            'progress' => [['boq_item_id' => $this->item->id, 'quantity' => 12.5]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $report->refresh();
        $this->assertSame(2, $report->labour()->count());
        $this->assertEquals(0, (float) $report->labour()->whereNotNull('subcontract_id')->value('cost'), 'subcontractor crews are counted, not costed');
        $this->assertSame('تأخر توريد الخرسانة', $report->tr('obstacles'));

        $this->post(route('facility.projects.site.equipment.store', $this->project), [
            'equipment_id' => $this->excavator->id, 'daily_report_id' => $report->id, 'hours' => 6, 'boq_item_id' => $this->item->id,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->balance('5500'), 'equipment of an unapproved report is not charged yet');
        $this->assertEquals(1006, (float) $this->excavator->fresh()->meter_hours);

        $this->post(route('facility.projects.site.daily.submit', [$this->project, $report]))->assertSessionHasNoErrors();
        $this->post(route('facility.projects.site.daily.approve', [$this->project, $report]))->assertSessionHasNoErrors();
        $this->assertSame('approved', $report->fresh()->status);

        $this->assertEquals(480, $this->balance('5300'));
        $this->assertEquals(-480, $this->balance('2170'));
        $this->assertEquals(1200, $this->balance('5500'));
        $this->assertEquals(-1200, $this->balance('5510'));
        $actual = app(ProjectCostService::class)->actualByType($this->project);
        $this->assertEquals(1200, $actual['equipment']);
        $byItem = app(ProjectCostService::class)->actualByItem($this->project);
        $this->assertEquals(480 + 1200, array_sum($byItem[$this->item->id] ?? []));
        $this->assertEquals([$this->item->id => 12.5], app(SiteOperationsService::class)->reportedProgress($this->project));

        // The project cost centre carries the equipment cost; the absorbed credit stays with the company
        $center = CostCenterService::forProject($this->project);
        $this->assertEquals(1200, (float) AccountingEntry::where('cost_center_id', $center->id)->where('reference_type', 'project_cost_entry')
            ->whereHas('account', fn ($q) => $q->where('account_code', '5500'))->sum('amount'));
        $this->assertNull(AccountingEntry::where('reference_type', 'equipment_log')->value('cost_center_id'));

        // Approved reports are locked
        $this->put(route('facility.projects.site.daily.update', [$this->project, $report]), ['weather' => 'rain'])->assertSessionHas('error');
        $this->assertSame('hot', $report->fresh()->weather);
    }

    public function test_direct_equipment_log_and_maintenance(): void
    {
        $this->post(route('facility.projects.site.equipment.store', $this->project), ['equipment_id' => $this->excavator->id, 'hours' => 8, 'log_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(1600, $this->balance('5500'));
        $log = EquipmentLog::firstOrFail();
        $this->assertNotNull($log->project_cost_entry_id);
        $this->assertSame($this->project->id, (int) $this->excavator->fresh()->current_product_id);

        $this->delete(route('facility.projects.site.equipment.destroy', [$this->project, $log]))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->balance('5500'));
        $this->assertEquals(0, $this->balance('5510'));
        $this->assertEquals(1000, (float) $this->excavator->fresh()->meter_hours);
        $this->assertSame(0, ProjectCostEntry::count());

        // Service due after the interval; maintenance resets it and posts to 5520 + VAT
        $this->assertFalse($this->excavator->fresh()->isServiceDue(), 'hours before registration do not count');
        $this->excavator->update(['meter_hours' => 1300]);
        DB::table('equipment_logs')->insert(['facility_id' => $this->facility->id, 'equipment_id' => $this->excavator->id, 'product_id' => $this->project->id,
            'log_date' => today(), 'hours' => 300, 'rate' => 0, 'cost' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue($this->excavator->fresh()->isServiceDue());
        $this->post(route('facility.equipment.maintenance.store', $this->excavator), [
            'type' => 'preventive', 'maintenance_date' => today()->toDateString(), 'meter_hours' => 1300, 'cost' => 900, 'vat_amount' => 135, 'paid_from' => '1100', 'description' => 'تغيير زيت وفلاتر',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->excavator->fresh()->isServiceDue());
        $this->assertEquals(900, $this->balance('5520'));
        $this->assertEquals(-1035, $this->balance('1100'));
        $this->get(route('facility.equipment.index'))->assertOk()->assertSee('EQ-01')->assertSee('تغيير زيت وفلاتر');
    }

    public function test_petty_cash_cycle(): void
    {
        $this->post(route('facility.petty-cash.store'), ['name' => 'عهدة م. سالم', 'custodian_user_id' => $this->user->id, 'product_id' => $this->project->id, 'limit_amount' => 5000])->assertSessionHasNoErrors();
        $fund = PettyCashFund::firstOrFail();
        $this->post(route('facility.petty-cash.top-up', $fund), ['amount' => 6000, 'paid_from' => '1100', 'transaction_date' => today()->toDateString()])->assertSessionHas('error');
        $this->post(route('facility.petty-cash.top-up', $fund), ['amount' => 1000, 'paid_from' => '1100', 'transaction_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->balance('1160'));
        $this->assertEquals(-1000, $this->balance('1100'));

        $this->post(route('facility.projects.site.petty.expense', [$this->project, $fund]), [
            'transaction_date' => today()->toDateString(), 'amount' => 200, 'vat_amount' => 30, 'cost_type' => 'materials', 'boq_item_id' => $this->item->id,
            'supplier_name' => 'محل الأمانة', 'receipt_number' => 'R-55', 'description' => 'مسامير وأسلاك',
        ])->assertSessionHasNoErrors();
        $tx = PettyCashTransaction::where('type', 'expense')->firstOrFail();
        $this->assertSame('pending', $tx->status);
        $this->assertEquals(1000, $this->balance('1160'), 'nothing posts before approval');
        // Pending expenses reduce what is still available
        $this->post(route('facility.projects.site.petty.expense', [$this->project, $fund]), [
            'transaction_date' => today()->toDateString(), 'amount' => 800, 'cost_type' => 'other', 'description' => 'كثير',
        ])->assertSessionHas('error');

        $this->post(route('facility.projects.site.petty.approve', [$this->project, $tx]))->assertSessionHasNoErrors();
        $this->assertEquals(770, $this->balance('1160'));
        $this->assertEquals(200, $this->balance('5200'));
        $this->assertEquals(30, $this->balance('1140'));
        $this->assertEquals(200, (float) ProjectCostEntry::where('source_type', 'petty_cash_transaction')->value('amount'));
        $this->assertEquals(770, app(SiteOperationsService::class)->fundBalance($fund)['balance']);

        // A company expense (no project) is an overhead
        $this->post(route('facility.petty-cash.expense', $fund), ['transaction_date' => today()->toDateString(), 'amount' => 70, 'description' => 'ضيافة'])->assertSessionHasNoErrors();
        $ov = PettyCashTransaction::where('type', 'expense')->where('status', 'pending')->firstOrFail();
        $this->assertNull($ov->product_id);
        $this->post(route('facility.petty-cash.decide', $ov), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(70, $this->balance('5600'));

        $this->post(route('facility.petty-cash.return', $fund), ['amount' => 700, 'paid_from' => '1100', 'transaction_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->balance('1160'));
        $this->get(route('facility.petty-cash.index'))->assertOk()->assertSee('عهدة م. سالم');
        $this->get(route('facility.projects.site', [$this->project, 'tab' => 'petty']))->assertOk()->assertSee('مسامير وأسلاك');
    }

    public function test_quality_and_safety(): void
    {
        $this->post(route('facility.hse.templates.store'), ['name' => 'استلام حديد قبل الصب', 'kind' => 'quality', 'items' => "الغطاء الخرساني\nأقطار الحديد حسب المخطط\n\nالتنظيف"])->assertSessionHasNoErrors();
        $tpl = InspectionTemplate::with('items')->firstOrFail();
        $this->assertCount(3, $tpl->items);
        [$a, $b, $c] = $tpl->items->pluck('id')->all();

        $this->post(route('facility.projects.site.hse.inspections.store', $this->project), [
            'inspection_template_id' => $tpl->id, 'inspection_date' => today()->toDateString(), 'boq_item_id' => $this->item->id,
            'answers' => [$a => 'pass', $b => 'fail', $c => 'na'], 'raise_ncr' => 1,
        ])->assertSessionHasNoErrors()->assertSessionMissing("error");
        $ncr = Ncr::firstOrFail();
        $this->assertSame('NCR-0001', $ncr->ref);
        $this->assertStringContainsString('أقطار الحديد', $ncr->tr('description'));
        $this->assertSame(50, (int) \App\Models\Inspection::value('score'));

        $this->post(route('facility.projects.site.hse.ncrs.update', [$this->project, $ncr]), ['status' => 'closed'])->assertSessionHas('error');
        $this->post(route('facility.projects.site.hse.ncrs.update', [$this->project, $ncr]), ['status' => 'closed', 'corrective_action' => 'إعادة تركيب الحديد'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $ncr->fresh()->status);

        $this->post(route('facility.projects.site.hse.incidents.store', $this->project), [
            'occurred_at' => now()->subDays(3)->format('Y-m-d H:i'), 'type' => 'lost_time', 'severity' => 'high', 'injured_count' => 1, 'lost_days' => 5, 'title' => 'سقوط من سقالة',
        ])->assertSessionHasNoErrors();
        $inc = SafetyIncident::firstOrFail();
        $this->assertSame('INC-0001', $inc->ref);
        DB::table('daily_reports')->insert(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'report_date' => today(), 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('daily_report_labour')->insert(['daily_report_id' => DB::getPdo()->lastInsertId(), 'trade' => 'labourer', 'workers' => 100, 'daily_rate' => 0, 'cost' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $k = app(SiteOperationsService::class)->safetyKpis($this->facility->id, $this->project->id);
        $this->assertSame(1, $k['lti']);
        $this->assertSame(3, $k['days_since_lti']);
        $this->assertSame(800, $k['man_hours']);
        $this->assertEquals(250, $k['ltifr']);

        $this->post(route('facility.projects.site.hse.incidents.close', [$this->project, $inc]), ['root_cause' => 'سقالة بدون حاجز', 'corrective_action' => 'تركيب حواجز'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $inc->fresh()->status);
        $this->assertSame('سقوط من سقالة', $inc->fresh()->tr('title'));
        $this->get(route('facility.hse.index'))->assertOk()->assertSee('استلام حديد قبل الصب');
        $this->get(route('facility.projects.site', [$this->project, 'tab' => 'hse']))->assertOk()->assertSee('NCR-0001');
    }

    public function test_warehouses_transfer_issue_and_count(): void
    {
        InventoryMovement::create(['facility_id' => $this->facility->id, 'description' => 'أسمنت', 'unit' => 'كيس', 'quantity' => 100, 'type' => 'in', 'created_by' => $this->user->id]);
        $this->post(route('facility.warehouses.store'), ['name' => 'مستودع الفيلا', 'product_id' => $this->project->id])->assertRedirect();
        $wh = Warehouse::firstOrFail();
        $this->assertSame('WH-01', $wh->code);

        $this->post(route('facility.warehouses.transfer'), ['from' => 'main', 'to' => $wh->id, 'description' => 'أسمنت', 'unit' => 'كيس', 'quantity' => 150])->assertSessionHas('error');
        $this->post(route('facility.warehouses.transfer'), ['from' => 'main', 'to' => $wh->id, 'description' => 'أسمنت', 'unit' => 'كيس', 'quantity' => 60])->assertSessionHasNoErrors();
        $svc = app(SiteOperationsService::class);
        $this->assertEquals(40, $svc->stockOf($this->facility->id, null, 'أسمنت', 'كيس'));
        $this->assertEquals(60, $svc->stockOf($this->facility->id, $wh->id, 'أسمنت', 'كيس'));

        // Issuing to the project is checked against the chosen store
        $this->post(route('facility.procurement.issue'), ['description' => 'أسمنت', 'unit' => 'كيس', 'quantity' => 50, 'product_id' => $this->project->id])->assertSessionHasErrors('quantity');
        $this->post(route('facility.procurement.issue'), ['description' => 'أسمنت', 'unit' => 'كيس', 'quantity' => 50, 'product_id' => $this->project->id, 'warehouse_id' => $wh->id])->assertSessionHasNoErrors();
        $this->assertEquals(10, $svc->stockOf($this->facility->id, $wh->id, 'أسمنت', 'كيس'));

        // Physical count: 8 bags found instead of 10, plus an unrecorded item
        $this->post(route('facility.warehouses.counts.store'), ['warehouse' => (string) $wh->id, 'count_date' => today()->toDateString()])->assertRedirect();
        $count = StockCount::with('lines')->firstOrFail();
        $this->assertCount(1, $count->lines);
        $this->assertEquals(10, (float) $count->lines[0]->system_qty);
        $this->put(route('facility.warehouses.counts.update', $count), [
            'lines' => [$count->lines[0]->id => ['counted_qty' => 8]],
            'new' => [['description' => 'رمل', 'unit' => 'م³', 'counted_qty' => 3]],
            'post' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('posted', $count->fresh()->status);
        $this->assertEquals(8, $svc->stockOf($this->facility->id, $wh->id, 'أسمنت', 'كيس'));
        $this->assertEquals(3, $svc->stockOf($this->facility->id, $wh->id, 'رمل', 'م³'));
        $this->assertSame(0, AccountingEntry::count(), 'stock movements only move quantities');

        $this->get(route('facility.warehouses.index', ['warehouse' => $wh->id]))->assertOk()->assertSee('مستودع الفيلا');
        $this->get(route('facility.warehouses.counts.show', $count))->assertOk();
        $this->get(route('facility.procurement.inventory'))->assertOk()->assertSee('من المستودع');
    }

    public function test_site_pages_and_permissions(): void
    {
        foreach (['daily', 'equipment', 'petty', 'hse'] as $tab) {
            $this->get(route('facility.projects.site', [$this->project, 'tab' => $tab]))->assertOk();
        }
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => today()->toDateString()]);
        $report = DailyReport::firstOrFail();
        $this->get(route('facility.projects.site', [$this->project, 'tab' => 'daily', 'report' => $report->id]))->assertOk()->assertSee('EQ-01');
        $this->get(route('facility.projects.show', $this->project))->assertOk()->assertSee(route('facility.projects.site', $this->project));

        $this->assertSame('site.daily.approve', \App\Support\FacilityAccess::required('facility.projects.site.daily.approve', 'POST'));
        $this->assertSame('pettycash.approve', \App\Support\FacilityAccess::required('facility.projects.site.petty.approve-reject', 'POST'));
        $this->assertSame('pettycash.edit', \App\Support\FacilityAccess::required('facility.projects.site.petty.expense', 'POST'));
        $this->assertSame('pettycash.approve', \App\Support\FacilityAccess::required('facility.petty-cash.top-up', 'POST'));
        $engineer = \App\Support\FacilityAccess::TEMPLATES['مهندس موقع'];
        $this->assertContains('site.daily.edit', $engineer);
        $this->assertNotContains('site.daily.approve', $engineer);
        $this->assertNotContains('pettycash.approve', $engineer);
    }
}

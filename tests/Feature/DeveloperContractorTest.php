<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\ReCost;
use App\Models\ReProject;
use App\Models\ReUnit;
use App\Models\User;
use App\Services\ContractingService;
use App\Services\CostCenterService;
use App\Services\ProjectCostService;
use App\Services\RealEstateService;
use App\Support\DevelopmentUnits;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** شركة تطور وتنفذ مشروعها بنفسها: رسملة تكاليف التنفيذ، شهادات الإنجاز، منع البيع المكرر، وأدوار المبيعات. */
class DeveloperContractorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private RealEstateService $svc;
    private ReProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $categoryId = DB::table('facility_categories')->insertGetId([
            'name' => 'Developer and contractor', 'platform_mode' => 'lifecycle', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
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
        if (!DB::table('cities')->where('is_active', true)->exists()) {
            DB::table('cities')->insert(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->svc = app(RealEstateService::class);
        $this->project = $this->svc->createProject($this->facility->id, [
            'code' => 'DEV-1', 'name' => 'برج التجربة', 'estimated_total_cost' => 1000000, 'revenue_method' => 'over_time',
        ]);
        $this->svc->addUnits($this->project, [
            ['unit_number' => '1', 'area' => 100, 'price' => 500000],
            ['unit_number' => '2', 'area' => 100, 'price' => 500000],
        ]);
        $this->svc->startConstruction($this->project, today());
    }

    private function wip(): float
    {
        return $this->svc->inventoryBalance($this->project->refresh(), RealEstateService::WIP[0]);
    }

    public function test_execution_costs_capitalise_into_the_project_and_reversals_follow(): void
    {
        $product = $this->project->product;
        $entry = app(ProjectCostService::class)->record($product, ['cost_type' => 'materials', 'amount' => 30000, 'paid_from' => '1200']);

        $this->assertSame(30000.0, $this->wip());
        $this->assertSame(30000.0, (float) ReCost::where('product_id', $product->id)->sum('amount'));
        $materials = ChartOfAccount::forCode($this->facility->id, \App\Support\ContractingLedger::code($this->facility->id, 'materials'));
        $this->assertSame(0, AccountingEntry::where('account_id', $materials->id)->count(), 'no expense on a development project');

        app(ProjectCostService::class)->remove($entry);
        $this->assertSame(0.0, $this->wip());
        $this->assertSame(0.0, (float) ReCost::where('product_id', $product->id)->sum('amount'));

        // Once the project is complete, later costs are expenses again
        $this->svc->complete($this->project->refresh(), today());
        app(ProjectCostService::class)->record($product, ['cost_type' => 'materials', 'amount' => 1000, 'paid_from' => '1200']);
        $this->assertSame(1, AccountingEntry::where('account_id', $materials->id)->count());
    }

    public function test_subcontract_cost_reaches_development_once_even_after_a_stale_retry(): void
    {
        $service = app(ContractingService::class);
        $sub = \App\Models\Subcontract::create([
            'facility_id' => $this->facility->id, 'product_id' => $this->project->product_id,
            'value' => 20000, 'retention_rate' => 0,
        ]);
        $draft = $service->createSubcontractCertificate($sub, 100, null, null);
        $stale = $draft->fresh();
        $approved = $service->approve($draft);
        $this->assertEquals(23000, $approved->invoice->remaining_amount);
        $this->assertSame(20000.0, $this->wip());
        $this->assertSame(20000.0, $this->svc->totalCost($this->project));

        try {
            $service->approve($stale);
            $this->fail('The same certificate was approved twice.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame($approved->invoice_id, $draft->fresh()->invoice_id);
        $this->assertSame(20000.0, $this->svc->totalCost($this->project));
    }

    public function test_development_includes_retention_once_across_progress_and_release(): void
    {
        $service = app(ContractingService::class);
        $sub = \App\Models\Subcontract::create([
            'facility_id' => $this->facility->id, 'product_id' => $this->project->product_id,
            'value' => 20000, 'retention_rate' => 10,
        ]);
        foreach ([40, 100] as $percent) {
            $cert = $service->approve($service->createSubcontractCertificate($sub, $percent, null, null));
            $this->assertEquals($percent * 200, $this->wip());
            $this->assertEquals($percent * 200, $this->svc->totalCost($this->project));
        }
        $release = $service->createRetentionRelease($this->project->product, 'subcontractor', null, $sub);
        $this->assertEquals(2000, $release->net_amount);
        $service->approve($release);
        $this->assertSame(20000.0, $this->wip());
        $this->assertSame(20000.0, $this->svc->totalCost($this->project));
    }


    public function test_voucher_settles_approved_subcontract_bill_and_reopens_it_on_void(): void
    {
        $service = app(ContractingService::class);
        $sub = \App\Models\Subcontract::create([
            'facility_id' => $this->facility->id, 'product_id' => $this->project->product_id,
            'value' => 20000, 'retention_rate' => 0,
        ]);
        $bill = $service->approve($service->createSubcontractCertificate($sub, 100, null, null))->invoice;
        $this->get(route('facility.accounting.vouchers.index', ['kind' => 'payment']))
            ->assertOk()->assertSee('voucherBill', false)->assertSee($bill->invoice_number);
        $url = route('facility.accounting.vouchers.store');
        $data = [
            'party_name' => 'مقاول', 'invoice_id' => $bill->id, 'kind' => 'payment', 'amount' => '10000.00',
            'expected_balance' => '23000.00', 'method' => 'bank_transfer', 'voucher_date' => today()->toDateString(),
            'cash_account_id' => ChartOfAccount::forCode($this->facility->id, '1200')->id,
        ];
        $this->post($url, ['kind' => 'receipt'] + $data)->assertSessionHasErrors('invoice_id');
        $this->post($url, ['amount' => 23001] + $data)->assertSessionHasErrors('invoice_id');
        $this->post($url, $data)->assertSessionHasNoErrors();
        $first = \App\Models\Voucher::where('invoice_id', $bill->id)->sole();
        $this->assertEquals($this->project->product_id, $first->product_id);
        $this->assertEquals('2100', $first->counterAccount->account_code);
        $this->assertEquals(13000, $bill->refresh()->remaining_amount);
        $this->assertEquals(10000, $bill->paid_amount);
        $this->assertSame('confirmed', $first->payment->rawStatus());
        $this->assertSame(2, AccountingEntry::where('reference_type', 'voucher')->where('reference_id', $first->id)
            ->where('cost_center_id', $this->project->cost_center_id)->count());
        $this->assertSame(2, AccountingEntry::where('reference_type', 'voucher')->where('reference_id', $first->id)->count());
        $this->get(route('facility.accounting.vouchers.show', $first))->assertOk()->assertSee($bill->invoice_number);
        $this->post($url, $data)->assertSessionHasErrors('invoice_id');
        $this->post($url, ['amount' => 13000, 'expected_balance' => 13000] + $data)->assertSessionHasNoErrors();
        $this->assertSame('paid', $bill->refresh()->status);
        $this->assertEquals(0, $bill->remaining_amount);
        $this->assertSame(2, $bill->payments()->count());
        $this->assertSame(2, \App\Models\Voucher::where('invoice_id', $bill->id)->count());
        $this->post(route('facility.accounting.vouchers.void', $first))->assertSessionHasNoErrors();
        $this->assertSame('void', $first->refresh()->status);
        $this->assertEquals(10000, $bill->refresh()->remaining_amount);
        $this->assertEquals(13000, $bill->paid_amount);
        $this->assertSame('sent', $bill->status);
        $this->assertSame(20000.0, $this->svc->totalCost($this->project));
    }


    public function test_client_certificate_on_own_project_is_a_completion_certificate(): void
    {
        $product = $this->project->product;
        $item = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $product->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 100, 'unit_rate' => 1000, 'sort' => 1]);
        $unit = ReUnit::where('product_id', $product->id)->orderBy('id')->first();
        $this->svc->createSale($this->project, ['unit_id' => $unit->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => today(), 'rett_borne_by' => 'buyer', 'buyer_is_citizen' => true, 'first_home' => false]);

        $svc = app(ContractingService::class);
        $cert = $svc->createClientCertificate($product, null, [$item->id => 40], 10, null, null);
        $this->assertSame(0.0, (float) $cert->retention_amount);
        $cert = $svc->approve($cert);

        $this->assertSame('approved', $cert->status);
        $this->assertNull($cert->invoice_id);
        $this->assertSame(0, \App\Models\Invoice::where('facility_id', $this->facility->id)->count());
        $this->assertSame(40.0, (float) $this->project->refresh()->certified_percent);
        $this->assertSame(200000.0, (float) $unit->sale()->first()->revenue_recognized, '40% of 500,000 over time');
    }

    public function test_generic_contracts_cannot_resell_a_development_unit(): void
    {
        [$sold, $free] = ReUnit::where('product_id', $this->project->product_id)->orderBy('id')->pluck('unit_product_id')->all();
        $this->svc->createSale($this->project, ['unit_id' => $sold, 'buyer_name' => 'مشتر', 'sale_date' => today(), 'rett_borne_by' => 'buyer', 'buyer_is_citizen' => true, 'first_home' => false, 'reserve_only' => true]);

        $this->assertNotNull(DevelopmentUnits::contractBlockReason($sold, 'sale'));
        $this->assertNotNull(DevelopmentUnits::contractBlockReason($sold, 'rent'));
        $this->assertNotNull(DevelopmentUnits::contractBlockReason($free, 'sale'), 'units are sold through the development sale');
        $this->assertNull(DevelopmentUnits::contractBlockReason($free, 'rent'), 'an unsold unit may be leased');
        $this->assertSame($this->project->id, DevelopmentUnits::projectFor($free)?->id);
    }

    public function test_sales_permissions_open_unit_sales_but_not_accounting(): void
    {
        $this->assertSame([['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
            [FacilityAccess::required('facility.accounting.real-estate.sales.store', 'GET'), FacilityAccess::required('facility.accounting.real-estate.sales.store', 'POST')]);
        $this->assertSame('accounting.edit', FacilityAccess::required('facility.accounting.real-estate.costs', 'POST'));
        $this->assertContains('units.sales.edit', FacilityAccess::templatePermissions('مدير مبيعات'));
        $this->assertNotContains('units.sales.edit', FacilityAccess::templatePermissions('مندوب مبيعات'));
        $this->assertNotContains('accounting.edit', FacilityAccess::templatePermissions('مدير مبيعات'));
    }

    public function test_payment_plan_by_construction_stage_splits_the_balance(): void
    {
        $unit = ReUnit::where('product_id', $this->project->product_id)->firstOrFail();
        $sale = $this->svc->createSale($this->project, [
            'unit_id' => $unit->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => '2026-01-01', 'down_payment' => 50000,
            'reserve_only' => true, 'rett_borne_by' => 'buyer',
            'milestones' => [['percent' => 10, 'due_date' => '2026-06-01'], ['percent' => 45, 'due_date' => '2026-12-01'], ['percent' => 45, 'due_date' => '2027-06-01']],
        ]);
        $plan = \App\Models\ReInstallment::where('re_sale_id', $sale->id)->orderBy('seq')->pluck('amount')->map(fn ($a) => (float) $a)->all();
        $this->assertSame([50000.0, 45000.0, 202500.0, 202500.0], $plan);

        $this->expectException(\DomainException::class);
        $other = ReUnit::where('product_id', $this->project->product_id)->where('status', 'available')->firstOrFail();
        $this->svc->createSale($this->project, [
            'unit_id' => $other->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => '2026-01-01', 'reserve_only' => true,
            'rett_borne_by' => 'buyer', 'milestones' => [['percent' => 60, 'due_date' => '2026-06-01']],
        ]);
    }

    public function test_bulk_pricing_changes_only_available_units(): void
    {
        [$a, $b] = ReUnit::where('product_id', $this->project->product_id)->orderBy('id')->get()->all();
        $this->svc->createSale($this->project, ['unit_id' => $a->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => '2026-01-01', 'reserve_only' => true, 'rett_borne_by' => 'buyer']);

        $this->assertSame(1, $this->svc->repriceUnits($this->project, 'per_m2', 6000));
        $this->assertSame(500000.0, $a->fresh()->price, 'a reserved unit keeps its price');
        $this->assertSame(600000.0, $b->fresh()->price);
        $this->svc->repriceUnits($this->project, 'percent', -10);
        $this->assertSame(540000.0, $b->fresh()->price);
    }

    public function test_profit_separates_reservations_cash_and_recognised_losses(): void
    {
        $p = $this->project;
        $unit = $p->units()->firstOrFail();
        $summary = fn () => $this->svc->profitability($p, $p->units()->with(['sale', 'unitProduct.attributes'])->get(), 0);
        $sale = $this->svc->createSale($p, [
            'unit_id' => $unit->unit_product_id, 'buyer_name' => 'Buyer', 'sale_date' => today()->toDateString(),
            'reserve_only' => true, 'price' => 400000, 'down_payment' => 50000, 'rett_borne_by' => 'buyer',
        ]);
        $reserved = $summary();
        $this->assertNull($reserved['units'][$unit->unit_product_id]['booked']);
        $this->assertSame(0.0, $reserved['booked']['profit']);
        $this->assertNull($reserved['booked']['margin']);
        $this->assertSame(-100000.0, $reserved['forecast']['profit']);
        $this->assertSame(-25.0, $reserved['units'][$unit->unit_product_id]['forecast']['margin']);

        $sale->update(['status' => 'contracted', 'revenue_recognized' => 200000, 'cost_recognized' => 250000]);
        $this->assertSame(-50000.0, $summary()['booked']['profit']);
        $this->assertSame(-25.0, $summary()['booked']['margin']);
        $this->assertSame($summary()['booked'], $this->svc->portfolio($this->facility->id)[0]['booked']);
        $this->get(route('facility.accounting.real-estate.show', $p))->assertOk()
            ->assertSee('development-profit')->assertSee('-50,000.00')->assertSee('-25.00%');
        $this->get(route('facility.accounting.real-estate.index'))->assertOk()->assertSee('-50,000.00');
        $sale->update(['status' => 'cancelled']);
        $this->assertSame(0.0, $summary()['booked']['profit']);
        $this->assertSame(1000000.0, $summary()['forecast']['revenue']);
        $p->estimated_total_cost = 0;
        $this->assertNull($summary()['forecast']);
    }

    public function test_missing_prices_do_not_create_a_fictitious_forecast(): void
    {
        $units = $this->project->units()->with(['sale', 'unitProduct.attributes'])->get();
        // Simulate a missing legacy listing without inserting an invalid unit.
        $units->first()->setRelation('unitProduct', null);
        $this->assertNull($this->svc->profitability($this->project, $units, 0)['forecast']);
    }

    public function test_developer_dashboard_figures(): void
    {
        [$a] = ReUnit::where('product_id', $this->project->product_id)->orderBy('id')->get()->all();
        $this->svc->createSale($this->project, ['unit_id' => $a->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => now()->subMonths(3)->toDateString(),
            'down_payment' => 100000, 'installments_count' => 4, 'every_months' => 1, 'reserve_only' => true, 'rett_borne_by' => 'buyer']);

        $d = $this->svc->developerDashboard($this->facility->id);
        $this->assertSame(['total' => 2, 'available' => 1, 'reserved' => 1, 'sold' => 0, 'handed_over' => 0], $d['units']);
        $this->assertSame(0.0, $d['sales_value']);
        $this->assertSame(0.0, $d['collected']);
        $this->assertSame(0, $d['overdue_count']);
        $this->assertSame(0.0, $d['overdue_amount']);
        $this->assertSame(500000.0, $d['reserved_value']);
        $this->assertSame(100000.0, $d['reserved_collected']);
        $this->assertSame(0, $d['projects'][0]['sold']);
        $this->assertSame(1, $d['projects'][0]['reserved']);
        $this->assertSame(1, $d['awaiting_signature']);
        $this->assertNull($this->svc->developerDashboard($this->facility->id + 999));

        $this->get(route('facility.dashboard'))->assertOk()->assertSee('developer-overview', false)->assertSee('DEV-1');
        $this->svc->confirm($a->fresh()->sale);
        $signed = $this->svc->developerDashboard($this->facility->id);
        $this->assertSame(500000.0, $signed['sales_value']);
        $this->assertSame(100000.0, $signed['collected']);
        $this->assertSame(2, $signed['overdue_count']);
        $this->assertSame(200000.0, $signed['overdue_amount']);
        $this->assertSame(0.0, $signed['reserved_value']);
    }

    public function test_warranty_after_handover_is_known_on_the_unit(): void
    {
        [$a] = ReUnit::where('product_id', $this->project->product_id)->orderBy('id')->get()->all();
        $sale = \App\Models\ReSale::create([
            'facility_id' => $this->facility->id, 'product_id' => $this->project->product_id, 'unit_product_id' => $a->unit_product_id,
            'contract_number' => 'RS-W', 'buyer_name' => 'مشتر', 'sale_date' => '2020-01-01', 'price' => 500000, 'status' => 'handed_over',
            'handed_over_at' => now()->subYears(2)->toDateString(), 'revenue_method' => 'over_time',
        ]);
        $w = DevelopmentUnits::warranties($this->facility->id)[$a->unit_product_id];
        $this->assertSame('RS-W', $w['contract']);
        $this->assertTrue($w['structure_covered']);
        $this->assertFalse($w['finishes_covered']);

        $this->get(route('facility.maintenance.create', ['product_id' => $a->unit_product_id]))->assertOk()->assertSee('data-warranty-box', false);
    }

    public function test_assignee_lists_hold_staff_not_clients(): void
    {
        if (!DB::table('roles')->where('name', 'client')->exists()) {
            DB::table('roles')->insert(['name' => 'client', 'created_at' => now(), 'updated_at' => now()]);
        }
        $client = User::factory()->create(['name' => 'عميل فقط']);
        $client->assignRole('client');
        $this->facility->users()->attach($client->id);
        $this->assertFalse($this->facility->staff()->whereKey($client->id)->exists());
        $this->get(route('facility.leads.create'))->assertOk()->assertDontSee('عميل فقط');
    }

    public function test_stage_payment_falls_due_when_its_completion_is_certified(): void
    {
        $unit = ReUnit::where('product_id', $this->project->product_id)->firstOrFail();
        $sale = $this->svc->createSale($this->project, [
            'unit_id' => $unit->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => '2026-01-01', 'down_payment' => 100000,
            'reserve_only' => true, 'rett_borne_by' => 'buyer',
            'milestones' => [['percent' => 50, 'due_date' => '2026-03-01', 'at_percent' => 50], ['percent' => 50, 'due_date' => '2026-04-01', 'at_percent' => 100]],
        ]);
        $stages = fn () => \App\Models\ReInstallment::where('re_sale_id', $sale->id)->whereNotNull('due_at_percent')->orderBy('seq')->get();
        $this->assertSame([50.0, 100.0], $stages()->pluck('due_at_percent')->map(fn ($p) => (float) $p)->all());
        $this->assertNull($stages()->first()->stage_reached_at);

        $d = $this->svc->developerDashboard($this->facility->id);
        $this->assertSame(0, $d['overdue_count'], 'a stage not yet reached is not overdue even though its expected date passed');

        $this->project->forceFill(['certified_percent' => 55])->save();
        $this->assertSame(1, $this->svc->stageReached($this->project->refresh(), \Illuminate\Support\Carbon::parse('2026-05-10')));
        [$first, $second] = $stages()->all();
        $this->assertSame('2026-05-10', $first->stage_reached_at->toDateString());
        $this->assertSame('2026-03-01', $first->due_date->toDateString(), 'an earlier expected date stays');
        $this->assertNull($second->stage_reached_at);
    }

    public function test_maintenance_request_on_a_sold_unit_links_the_sale_and_warranty(): void
    {
        [$a] = ReUnit::where('product_id', $this->project->product_id)->orderBy('id')->get()->all();
        $sale = \App\Models\ReSale::create([
            'facility_id' => $this->facility->id, 'product_id' => $this->project->product_id, 'unit_product_id' => $a->unit_product_id,
            'contract_number' => 'RS-M', 'buyer_name' => 'مشتر', 'sale_date' => '2025-01-01', 'price' => 500000, 'status' => 'handed_over',
            'handed_over_at' => now()->subMonths(6)->toDateString(), 'revenue_method' => 'over_time',
        ]);
        $this->post(route('facility.maintenance.store'), [
            'product_id' => $a->unit_product_id, 'title' => 'تسرب', 'description' => 'تسرب مياه', 'type' => 'maintenance', 'priority' => 'medium',
        ])->assertSessionHasNoErrors();
        $req = \App\Models\MaintenanceRequest::latest('id')->firstOrFail();
        $this->assertSame($sale->id, (int) $req->re_sale_id);
        $this->assertSame('finishes', $req->warranty_scope, 'six months after handover the finishes warranty still runs');

        DevelopmentUnits::saveWarrantyYears($this->facility->id, 10, 0);
        $this->assertFalse(DevelopmentUnits::warranties($this->facility->id)[$a->unit_product_id]['finishes_covered']);
        $this->post(route('facility.accounting.real-estate.warranty'), ['structure_years' => 12, 'finishes_years' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['structure' => 12, 'finishes' => 2], DevelopmentUnits::warrantyYears($this->facility->id));
    }

    public function test_sales_manager_may_reprice_units(): void
    {
        $this->assertSame([['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
            [FacilityAccess::required('facility.accounting.real-estate.prices', 'GET'), FacilityAccess::required('facility.accounting.real-estate.prices', 'POST')]);
    }

    public function test_development_projects_get_development_stages(): void
    {
        $stage = \App\Models\CategoryProductLifecycleStage::find($this->project->product->lifecycle_stage_id);
        // setUp starts construction, which moves the project from "land" to "execution" in the development set
        $this->assertSame('execution', $stage?->key);
        $this->assertTrue(\App\Models\CategoryProductLifecycleStage::where('category_id', $stage->category_id)->where('key', 'land')->exists());
        $this->assertEqualsCanonicalizing(['ar', 'en', 'ur', 'zh'], $stage->translations()->pluck('locale')->all());
    }

    public function test_handover_waits_until_the_schedule_is_complete(): void
    {
        $product = $this->project->product->refresh();
        $from = $product->lifecycle_stage_id;
        foreach ([[100, 60], [50, 40]] as [$progress, $weight]) {
            \App\Models\ProjectPhase::create(['facility_id' => $this->facility->id, 'product_id' => $product->id, 'progress' => $progress, 'weight' => $weight]);
        }

        // 100×60% + 50×40% = 80%: the next stage (handover) is refused and the project stays put
        $this->from(route('facility.projects.show', $product))
            ->post(route('facility.projects.advance', $product))
            ->assertSessionHasErrors('stage_id');
        $this->assertSame($from, $product->refresh()->lifecycle_stage_id);

        \App\Models\ProjectPhase::where('product_id', $product->id)->update(['progress' => 100]);
        $this->from(route('facility.projects.show', $product))
            ->post(route('facility.projects.advance', $product))
            ->assertSessionHasNoErrors();
        $this->assertSame('handover', \App\Models\CategoryProductLifecycleStage::find($product->refresh()->lifecycle_stage_id)?->key);
    }
}

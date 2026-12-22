<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Facility;
use App\Models\Product;
use App\Models\ReProject;
use App\Models\ReSale;
use App\Models\ReUnit;
use App\Models\User;
use App\Services\JournalService;
use App\Services\RealEstateCatalog;
use App\Services\RealEstateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** التطوير العقاري: مخزون المشاريع، البيع على الخارطة ووافي، الإيراد (IFRS 15)، التمويل (IAS 23)، وضريبة التصرفات العقارية. */
class RealEstateDevelopmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private RealEstateService $svc;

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
        $this->svc = app(RealEstateService::class);
    }

    private function balance(string $code): float
    {
        $a = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->firstOrFail();
        $net = (float) AccountingEntry::where('account_id', $a->id)->selectRaw("COALESCE(SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END),0) n")->value('n');

        return round($a->normal_balance === 'credit' ? -$net : $net, 2);
    }

    private function units(ReProject $p, array $rows): array
    {
        $this->svc->addUnits($p, $rows);

        return ReUnit::where('product_id', $p->product_id)->orderBy('id')->get()->all();
    }

    public function test_off_plan_project_over_time_revenue_escrow_loans_and_rett(): void
    {
        try {
            $this->svc->createProject($this->facility->id, ['code' => 'X', 'name' => 'بدون ترخيص', 'is_off_plan' => true]);
            $this->fail('off-plan without a Wafi licence must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('وافي', $e->getMessage());
        }

        $p = $this->svc->createProject($this->facility->id, [
            'code' => 'MAJ-1', 'name' => 'أبراج الماجدية', 'is_off_plan' => true, 'wafi_license_number' => 'W-2026-117',
            'estimated_total_cost' => 1000000, 'escrow_retention_percent' => 10, 'consultant_name' => 'مكتب استشاري',
        ]);
        $this->assertSame('over_time', $p->revenue_method);
        $this->assertSame('117' . str_pad((string) $p->id, 3, '0', STR_PAD_LEFT), $p->escrow_account_code);
        $this->assertNotNull($p->cost_center_id);
        [$u1, $u2] = $this->units($p, [
            ['building' => 'A', 'unit_number' => '101', 'area' => 100, 'price' => 600000],
            ['building' => 'A', 'unit_number' => '102', 'area' => 100, 'price' => 600000],
        ]);

        // The project and its units live in the products catalogue; descriptive data are attributes
        $product = $p->product;
        $this->assertSame(RealEstateCatalog::PROJECT, $product->category->system_key);
        $this->assertSame('أبراج الماجدية', $product->title);
        $this->assertSame('W-2026-117', $product->getAttributeValueByKey('wafi_license_number'));
        $this->assertSame('W-2026-117', $p->wafi_license_number);
        $this->assertSame('مكتب استشاري', $p->consultant_name);
        $this->assertSame((int) $product->id, (int) CostCenter::find($p->cost_center_id)->product_id);
        $unitProduct = $u1->unitProduct;
        // The old text "building" is now a node of the project tree, and the unit sits under it
        $buildingNode = Product::find($unitProduct->parent_id);
        $this->assertSame((int) $product->id, (int) $buildingNode->parent_id);
        $this->assertSame('A', $buildingNode->title);
        $this->assertTrue((bool) $unitProduct->level?->is_sellable);
        $this->assertSame(RealEstateCatalog::UNIT, $unitProduct->category->system_key);
        $this->assertSame('A-101', $unitProduct->title);
        $this->assertSame('100', $unitProduct->getAttributeValueByKey('area'));
        $this->assertSame('600000', $unitProduct->getAttributeValueByKey('listed_price'));
        $this->assertSame('A', $u1->building);
        $this->assertEquals(600000, $u1->price);
        $this->assertSame(1, Product::where('parent_id', $product->id)->count());
        $this->assertSame(2, Product::where('parent_id', $buildingNode->id)->count());
        try {
            $this->svc->addUnits($p, [['building' => 'A', 'unit_number' => '101', 'area' => 90, 'price' => 1]]);
            $this->fail('a duplicate unit must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('مكررة', $e->getMessage());
        }

        // Land while planning → 1410, then into development 1420 when construction starts
        $this->svc->addCost($p, 'land', 200000, '2026-01-10');
        $this->assertEquals(200000, $this->balance('1410'));
        $p = $this->svc->startConstruction($p, '2026-02-01');
        $this->assertEquals(0, $this->balance('1410'));
        $this->assertEquals(200000, $this->balance('1420'));

        // Sale 1: a citizen's first home under SAR 1M → no transaction tax; sale 2: buyer bears 5%
        $s1 = $this->svc->createSale($p, ['unit_id' => $u1->unit_product_id, 'buyer_name' => 'مشتري أول', 'first_home' => true, 'buyer_is_citizen' => true,
            'sale_date' => '2026-03-01', 'down_payment' => 60000, 'installments_count' => 3, 'every_months' => 3]);
        $this->assertSame('contracted', $s1->status);
        $this->assertEquals(600000, (float) $s1->rett_exemption);
        $this->assertEquals(0, (float) $s1->rett_amount);
        $this->assertCount(4, $s1->installments);
        $this->assertEquals(600000, round((float) $s1->installments->sum('amount'), 2));
        $this->assertSame('paid', $s1->installments->first()->status);

        $s2 = $this->svc->createSale($p, ['unit_id' => $u2->unit_product_id, 'buyer_name' => 'مشتري ثان', 'first_home' => false, 'sale_date' => '2026-03-05',
            'down_payment' => 120000, 'installments' => [['due_date' => '2026-12-01', 'amount' => 480000]]]);
        $this->assertEquals(30000, (float) $s2->rett_amount);
        $this->assertEquals(30000, $this->balance('2195'));
        $this->assertEquals(30000, $this->balance('1330'));
        $this->assertSame('sold', $u2->fresh()->status);

        // Wafi: buyer money only into escrow
        $this->assertEquals(180000, $this->balance($p->escrow_account_code));
        $this->assertEquals(180000, $this->balance('2180'));
        try {
            $this->svc->collect($s1->fresh(), 1000, '2026-03-10', 'price', '1200');
            $this->fail('off-plan collection into a normal bank account must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('الضمان', $e->getMessage());
        }

        // Development cost → 50% complete by cost (400,000 of 800,000 development budget)
        $this->svc->addCost($p, 'development', 400000, '2026-06-30');
        $this->assertEquals(50.0, $this->svc->measuredCompletion($p));
        $this->svc->recognizeProgress($p, '2026-06-30');
        $this->assertEquals(600000, $this->balance('4400'));         // 2 × 600,000 × 50%
        $this->assertEquals(500000, $this->balance('5810'));         // 2 × 500,000 share × 50%
        $this->assertEquals(100000, $this->balance('1420'));
        $this->assertEquals(0, $this->balance('2180'));
        $this->assertEquals(420000, $this->balance('1340'));         // revenue 600,000 − collections 180,000

        // Escrow withdrawals: certified 50% → 90,000; retention 10% is held until completion
        $pos = $this->svc->escrowPosition($p->fresh(), 50);
        $this->assertEquals(90000, $pos['available']);
        $this->assertEquals(18000, $pos['retention']);
        try {
            $this->svc->withdrawEscrow($p->fresh(), 100000, '2026-07-01', 50, 'CERT-1');
            $this->fail('withdrawal over the certified limit must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('يتجاوز', $e->getMessage());
        }
        try {
            $this->svc->withdrawEscrow($p->fresh(), 10000, '2026-07-01', 50, '');
            $this->fail('withdrawal without a certificate must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('شهادة', $e->getMessage());
        }
        $this->svc->withdrawEscrow($p->fresh(), 90000, '2026-07-01', 50, 'CERT-1');
        $this->assertEquals(90000, $this->balance($p->escrow_account_code));
        $this->assertEquals(50.0, (float) $p->fresh()->certified_percent);
        $statement = $this->svc->escrowStatement($p->fresh());
        $this->assertCount(3, $statement['rows']);
        $this->assertEquals(90000, $statement['rows']->last()['balance']);

        // Project loan: interest capitalised while under construction (IAS 23), once a month
        $loan = $this->svc->createLoan($this->facility->id, ['product_id' => $p->product_id, 'lender' => 'بنك محلي', 'principal' => 500000, 'annual_rate' => 6, 'start_date' => '2026-07-01', 'term_months' => 36]);
        $this->assertEquals(500000, $this->balance('2510'));
        $r = $this->svc->accrueInterest($this->facility->id, '2026-07');
        $this->assertEquals(2500, $r['capitalised']);
        $this->assertEquals(0, $r['expensed']);
        $this->assertEquals(0, $this->svc->accrueInterest($this->facility->id, '2026-07')['count']);
        $this->assertEquals(102500, $this->balance('1420'));
        $this->svc->repayLoan($loan, 100000, 2500, '2026-08-01');
        $this->assertEquals(400000, $this->balance('2510'));
        $this->assertEquals(0, $this->balance('2190'));

        // Completion: final allocation, revenue to 100%, nothing left in inventory because both units are sold
        $this->svc->addCost($p, 'development', 397500, '2026-09-30');
        $p = $this->svc->complete($p->fresh(), '2026-10-15');
        $this->assertSame('completed', $p->status);
        $this->assertEquals(500000, (float) $u1->fresh()->allocated_cost);
        $this->assertEquals(1200000, $this->balance('4400'));
        $this->assertEquals(1000000, $this->balance('5810'));
        $this->assertEquals(0, $this->balance('1420'));
        $this->assertEquals(0, $this->balance('1430'));
        $this->assertEquals(1020000, $this->balance('1340'));

        // Interest after completion is expensed
        $this->assertEquals(2000, $this->svc->accrueInterest($this->facility->id, '2026-10')['expensed']);
        $this->assertEquals(2000, $this->balance('5670'));

        // Handover needs the transaction tax paid to ZATCA first
        $s2 = $s2->fresh();
        try {
            $this->svc->handOver($s2, '2026-10-20');
            $this->fail('handover before paying the transaction tax must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ضريبة التصرفات', $e->getMessage());
        }
        $this->svc->collect($s2, 30000, '2026-10-18', 'rett');
        $this->svc->payRett($s2->fresh(), '2026-10-19');
        $this->assertEquals(0, $this->balance('2195'));
        $s2 = $this->svc->handOver($s2->fresh(), '2026-10-20');
        $this->assertSame('handed_over', $s2->status);
        $this->assertEquals(480000, $this->balance('1330'));         // contract asset became a receivable
        $this->assertEquals(540000, $this->balance('1340'));
        $this->svc->collect($s2, 480000, '2026-12-01');
        $this->assertEquals(0, $this->balance('1330'));
        $this->assertSame('paid', $s2->installments()->orderByDesc('seq')->first()->status);

        // After completion the retention is released: everything in escrow may be withdrawn
        $this->assertEquals(570000, $this->svc->escrowPosition($p->fresh())['available']);

        $rett = $this->svc->rettReport($this->facility->id, '2026-01-01', '2026-12-31');
        $this->assertEquals(1200000, $rett['totals']['price']);
        $this->assertEquals(600000, $rett['totals']['exemption']);
        $this->assertEquals(30000, $rett['totals']['rett']);
        $this->assertEquals(0, $rett['totals']['unpaid']);

        $this->assertSame([], JournalService::integrity($this->facility->id)['unbalanced']->all());
    }

    public function test_completed_project_point_in_time_sale_and_seller_borne_tax(): void
    {
        $p = $this->svc->createProject($this->facility->id, ['code' => 'VIL', 'name' => 'فلل', 'estimated_total_cost' => 800000]);
        $this->assertSame('point_in_time', $p->revenue_method);
        $this->assertNull($p->escrow_account_code);
        [$big, $small] = $this->units($p, [
            ['unit_number' => 'V1', 'area' => 150, 'price' => 1000000, 'unit_type' => 'residential'],
            ['unit_number' => 'V2', 'area' => 50, 'price' => 400000],
        ]);
        $this->svc->addCost($p, 'land', 300000, '2026-01-05', '1200');
        $p = $this->svc->startConstruction($p, '2026-01-10');
        $this->svc->addCost($p, 'development', 500000, '2026-05-31');

        $sale = $this->svc->createSale($p, ['unit_id' => $big->unit_product_id, 'buyer_name' => 'مستثمر', 'sale_date' => '2026-06-01', 'rett_borne_by' => 'seller',
            'down_payment' => 200000, 'installments_count' => 1]);
        $this->assertEquals(50000, $this->balance('5680'));          // seller bears 5% on 1,000,000
        $this->assertEquals(200000, $this->balance('2180'));
        $this->assertEquals(-100000, $this->balance('1200'));       // land paid from the bank −300,000, down payment +200,000
        try {
            $this->svc->handOver($sale, '2026-06-10');
            $this->fail('handover before completion must be refused');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('إكمال', $e->getMessage());
        }
        $this->assertEquals(0, $this->balance('4400'));              // point in time: nothing before handover

        $p = $this->svc->complete($p->fresh(), '2026-09-30');
        $this->assertEquals(600000, (float) $big->fresh()->allocated_cost);   // by area 150 / 200
        $this->assertEquals(200000, (float) $small->fresh()->allocated_cost);
        $this->assertEquals(800000, $this->balance('1430'));
        $this->assertEquals(0, $this->balance('1420'));

        $this->svc->payRett($sale->fresh(), '2026-10-01');
        $this->svc->handOver($sale->fresh(), '2026-10-02');
        $this->assertEquals(1000000, $this->balance('4400'));
        $this->assertEquals(600000, $this->balance('5810'));
        $this->assertEquals(200000, $this->balance('1430'));         // the unsold villa
        $this->assertEquals(0, $this->balance('2180'));
        $this->assertEquals(800000, $this->balance('1330'));

        $rows = $this->svc->portfolio($this->facility->id);
        $this->assertEquals(200000, $rows[0]['finished']);
        $this->assertEquals(1, $rows[0]['available']);
    }

    public function test_screens_and_actions_through_routes(): void
    {
        $this->post(route('facility.accounting.real-estate.store'), ['code' => 'R1', 'name' => 'مشروع الروضة', 'revenue_method' => 'point_in_time', 'allocation_basis' => 'value', 'estimated_total_cost' => 500000])
            ->assertRedirect();
        $p = ReProject::where('facility_id', $this->facility->id)->where('code', 'R1')->firstOrFail();
        $this->post(route('facility.accounting.real-estate.units', $p), ['units' => [['unit_number' => '1', 'area' => 120, 'price' => 700000], ['unit_number' => '2', 'area' => 120, 'price' => 700000]]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('facility.accounting.real-estate.costs', $p), ['cost_type' => 'land', 'amount' => 250000, 'entry_date' => '2026-02-01', 'credit_account' => '1200'])
            ->assertSessionHas('success');
        $unit = ReUnit::where('product_id', $p->product_id)->first();
        $this->post(route('facility.accounting.real-estate.sales.store', $p), ['unit_id' => $unit->unit_product_id, 'buyer_name' => 'عميل', 'sale_date' => '2026-02-10',
            'down_payment' => 70000, 'installments_count' => 2, 'every_months' => 6, 'first_home' => 1, 'buyer_is_citizen' => 1, 'rett_borne_by' => 'buyer'])
            ->assertSessionHas('success');
        $this->assertSame(1, ReSale::where('product_id', $p->product_id)->count());

        $this->get(route('facility.accounting.real-estate.index'))->assertOk()->assertSee('مشروع الروضة');
        $this->get(route('facility.accounting.real-estate.show', $p))->assertOk()->assertSee('عميل')->assertSee('250,000.00');
        $this->get(route('facility.accounting.real-estate.rett', ['from' => '2026-01-01', 'to' => '2026-12-31']))->assertOk()->assertSee('ضريبة التصرفات العقارية');

        // Descriptive fields are edited as product attributes
        $this->put(route('facility.accounting.real-estate.update', $p), ['name' => 'مشروع الروضة 2', 'consultant_name' => 'دار الهندسة', 'escrow_iban' => 'SA0380000000608010167519'])
            ->assertSessionHas('success');
        $this->assertSame('دار الهندسة', $p->fresh()->consultant_name);
        $this->assertSame('مشروع الروضة 2', $p->fresh()->product->title);
        $this->put(route('facility.accounting.real-estate.update', $p), ['name' => 'x', 'escrow_iban' => '123'])->assertSessionHasErrors('escrow_iban');

        // An error from the rules comes back as a message, not a crash
        $this->post(route('facility.accounting.real-estate.handover', ReSale::first()), ['date' => '2026-03-01'])->assertSessionHas('error');

        // Another company's project is not reachable
        $other = $this->makeFacilityUser();
        $this->actingAs($other)->get(route('facility.accounting.real-estate.show', $p))->assertNotFound();
    }

    public function test_off_plan_cancellation_reverses_revenue_refunds_from_escrow_and_frees_the_unit(): void
    {
        $p = $this->svc->createProject($this->facility->id, ['code' => 'CAN', 'name' => 'إلغاء', 'is_off_plan' => true, 'wafi_license_number' => 'W-9', 'estimated_total_cost' => 1000000]);
        [$u1] = $this->units($p, [
            ['unit_number' => '1', 'area' => 100, 'price' => 600000],
            ['unit_number' => '2', 'area' => 100, 'price' => 600000],
        ]);
        $this->svc->addCost($p, 'land', 200000, '2026-01-10');
        $p = $this->svc->startConstruction($p, '2026-02-01');
        $sale = $this->svc->createSale($p, ['unit_id' => $u1->unit_product_id, 'buyer_name' => 'مشتر متراجع', 'sale_date' => '2026-03-01',
            'down_payment' => 120000, 'installments_count' => 4, 'every_months' => 3]);
        $this->assertEquals(30000, (float) $sale->rett_amount);
        $this->svc->collect($sale->fresh(), 30000, '2026-03-02', 'rett');
        $this->svc->addCost($p, 'development', 400000, '2026-06-30');
        $this->svc->recognizeProgress($p->fresh(), '2026-06-30');
        $this->assertEquals(300000, $this->balance('4400'));
        $this->assertEquals(250000, $this->balance('5810'));
        $this->assertEquals(180000, $this->balance('1340'));
        $this->svc->withdrawEscrow($p->fresh(), 60000, '2026-07-01', 50, 'CERT-1');

        // Guards: a reason is required, the kept amount cannot exceed what was collected, escrow must cover the refund
        foreach ([[0, ''], [130000, 'x'], [20000, 'تعثر المشتري']] as [$forfeit, $reason]) {
            try {
                $this->svc->cancelSale($sale->fresh(), '2026-07-15', $forfeit, $reason);
                $this->fail('cancellation must be refused');
            } catch (\DomainException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertSame('contracted', $sale->fresh()->status);

        // Keep 60,000 under the contract, return 60,000 from escrow
        $sale = $this->svc->cancelSale($sale->fresh(), '2026-07-15', 60000, 'تعثر المشتري');
        $this->assertSame('cancelled', $sale->status);
        $this->assertEquals(60000, (float) $sale->refunded_amount);
        $this->assertEquals(60000, (float) $sale->forfeited_amount);
        $this->assertSame('available', $u1->fresh()->status);
        $this->assertSame(0, $sale->installments()->where('status', 'pending')->count());

        $this->assertEquals(0, $this->balance('4400'));
        $this->assertEquals(0, $this->balance('5810'));
        $this->assertEquals(600000, $this->balance('1420'));       // the unit's cost is back in inventory
        $this->assertEquals(0, $this->balance('1340'));
        $this->assertEquals(0, $this->balance('2180'));
        $this->assertEquals(60000, $this->balance('4960'));
        $this->assertEquals(0, $this->balance($p->escrow_account_code));
        $this->assertEquals(0, $this->balance('2195'));             // unpaid tax cancelled
        $this->assertEquals(0, $this->balance('1330'));             // and the tax the buyer paid returned
        $this->assertEquals(60000, $this->balance('1200'));        // tax 30,000 in and back out; the earlier escrow withdrawal 60,000
        $statement = $this->svc->escrowStatement($p->fresh());
        $this->assertCount(3, $statement['rows']);                // deposit, certified withdrawal, refund
        $this->assertStringContainsString('إلغاء', $statement['rows']->last()['description']);
        $this->assertEquals(60000, $statement['rows']->last()['out']);
        $this->assertEquals(0, $statement['rows']->last()['balance']);

        // The unit can be sold again
        $again = $this->svc->createSale($p->fresh(), ['unit_id' => $u1->unit_product_id, 'buyer_name' => 'مشتر جديد', 'first_home' => true, 'sale_date' => '2026-08-01', 'down_payment' => 600000]);
        $this->assertSame('contracted', $again->status);
        $this->assertSame([], JournalService::integrity($this->facility->id)['unbalanced']->all());
    }

    public function test_cancelling_after_the_seller_paid_the_tax_claims_it_back_through_the_route(): void
    {
        $p = $this->svc->createProject($this->facility->id, ['code' => 'PIT', 'name' => 'نقطة زمنية']);
        [$u] = $this->units($p, [['unit_number' => '1', 'area' => 100, 'price' => 500000]]);
        $sale = $this->svc->createSale($p, ['unit_id' => $u->unit_product_id, 'buyer_name' => 'عميل', 'sale_date' => '2026-03-01', 'rett_borne_by' => 'seller', 'down_payment' => 100000]);
        $this->svc->payRett($sale->fresh(), '2026-03-05');
        $this->assertEquals(25000, $this->balance('5680'));
        $this->assertEquals(75000, $this->balance('1200'));

        $this->post(route('facility.accounting.real-estate.cancel', $sale), ['date' => '2026-04-01'])->assertSessionHasErrors('reason');
        $this->post(route('facility.accounting.real-estate.cancel', $sale), ['date' => '2026-04-01', 'reason' => 'طلب المشتري'])->assertSessionHas('success');
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertEquals(0, $this->balance('2180'));
        $this->assertEquals(-25000, $this->balance('1200'));        // 100,000 in, 25,000 tax, 100,000 back to the buyer
        $this->assertEquals(25000, $this->balance('1360'));         // claimed back from ZATCA
        $this->assertEquals(0, $this->balance('5680'));
        $this->post(route('facility.accounting.real-estate.cancel', $sale), ['date' => '2026-04-02', 'reason' => 'مرة ثانية'])->assertSessionHas('error');
        $this->get(route('facility.accounting.real-estate.show', $p))->assertOk()->assertSee('طلب المشتري');
    }
}

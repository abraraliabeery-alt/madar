<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\ContractClaim;
use App\Models\DelayTerm;
use App\Models\Facility;
use App\Models\PaymentCertificate;
use App\Models\PaymentCertificateItem;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\RetentionReleasePlan;
use App\Models\Subcontract;
use App\Models\SubcontractGuarantee;
use App\Models\User;
use App\Models\VariationOrder;
use App\Services\ContractClaimsService;
use App\Services\ContractService;
use App\Services\CostCenterService;
use App\Services\ProjectCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** المطالبات وتمديد المدة، غرامات التأخير، جدول الإفراج عن المحتجز، ضمانات مقاولي الباطن، والمسار الحرج. */
class ContractClaimsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private Product $project;
    private BoqItem $item;
    private Subcontract $sub;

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
        DB::table('product_translations')->insert(['product_id' => $this->project->id, 'locale' => 'ar', 'title' => 'مدرسة', 'created_at' => now(), 'updated_at' => now()]);
        app(ContractService::class)->createContract([
            'contract_type' => 'execution', 'product_id' => $this->project->id, 'facility_id' => $this->facility->id,
            'owner_id' => $this->user->id, 'client_name' => 'وزارة', 'created_by' => $this->user->id, 'status' => 'active',
            'start_date' => today()->subMonths(6)->toDateString(), 'end_date' => today()->subDays(40)->toDateString(), 'total_amount' => 100000, 'deposit_amount' => 0,
            'is_active' => 1, 'is_verified' => 0, 'total_installments' => 1, 'paid_installments' => 0, 'late_fee_rate' => 0,
            'late_fee_amount' => 0, 'early_payment_discount' => 0,
        ]);
        $this->item = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 100, 'unit_rate' => 1000, 'sort' => 1]);
        $this->item->translations()->create(['locale' => 'ar', 'description' => 'خرسانة']);
        $this->sub = Subcontract::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'value' => 40000, 'retention_rate' => 5, 'status' => 'active']);
        $this->sub->translations()->create(['locale' => 'ar', 'subcontractor_name' => 'مؤسسة البلاط', 'scope' => 'بلاط']);
    }

    private function balance(string $code): float
    {
        $account = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->first();
        if (!$account) {
            return 0.0;
        }
        $e = AccountingEntry::where('account_id', $account->id);

        return round((float) (clone $e)->where('entry_type', 'debit')->sum('amount') - (float) (clone $e)->where('entry_type', 'credit')->sum('amount'), 2);
    }

    public function test_client_claim_becomes_variation_and_extension(): void
    {
        $before = app(ProjectCostService::class)->contractValue($this->project);
        $this->post(route('facility.projects.claims.store', $this->project), [
            'party' => 'client', 'type' => 'both', 'title' => 'تأخر تسليم الموقع', 'basis' => 'البند 42', 'claimed_days' => 30, 'claimed_amount' => 50000,
        ])->assertSessionHasNoErrors();
        $claim = ContractClaim::firstOrFail();
        $this->assertSame('CLM-001', $claim->ref);
        $this->assertSame('draft', $claim->status);
        $this->post(route('facility.projects.claims.decide', [$this->project, $claim]), ['decision' => 'submitted'])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.claims.decide', [$this->project, $claim]), ['decision' => 'approved', 'approved_days' => 20, 'approved_amount' => 30000, 'decision_notes' => 'اعتماد جزئي'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $claim->refresh();
        $this->assertSame('partial', $claim->status);
        $vo = VariationOrder::findOrFail($claim->variation_order_id);
        $this->assertSame('approved', $vo->status);
        $this->assertEquals(30000, (float) $vo->amount);
        $this->assertSame(0, (int) $vo->time_impact_days, 'the days stay on the claim, not counted twice');
        $this->assertEquals($before + 30000, app(ProjectCostService::class)->contractValue($this->project));
        $this->assertSame(20, app(ContractClaimsService::class)->extensionDays($this->project));
        // A decided claim can't be decided again
        $this->post(route('facility.projects.claims.decide', [$this->project, $claim]), ['decision' => 'rejected'])->assertSessionHas('error');

        // Subcontractor claim raises the subcontract value; a rejected one changes nothing
        $this->post(route('facility.projects.claims.store', $this->project), ['party' => 'subcontractor', 'subcontract_id' => $this->sub->id, 'type' => 'cost', 'title' => 'أعمال إضافية', 'claimed_amount' => 5000])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.claims.store', $this->project), ['party' => 'subcontractor', 'subcontract_id' => $this->sub->id, 'type' => 'time', 'title' => 'تمديد', 'claimed_days' => 10])->assertSessionHasNoErrors();
        [$c1, $c2] = ContractClaim::where('party', 'subcontractor')->orderBy('id')->get()->all();
        $this->assertSame('SCL-001', $c1->ref);
        $this->post(route('facility.projects.claims.decide', [$this->project, $c1]), ['decision' => 'approved', 'approved_amount' => 5000])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.claims.decide', [$this->project, $c2]), ['decision' => 'rejected'])->assertSessionHasNoErrors();
        $this->assertEquals(45000, (float) $this->sub->fresh()->value);
        $this->assertSame(0, app(ContractClaimsService::class)->extensionDays($this->project, 'subcontractor', $this->sub->id));
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'claims']))->assertOk()->assertSee('CLM-001')->assertSee('مؤسسة البلاط');
    }

    public function test_delay_penalties(): void
    {
        $this->post(route('facility.projects.delay.store', $this->project), [
            'party' => 'client', 'completion_date' => today()->subDays(40)->toDateString(), 'rate_type' => 'percent', 'rate' => 0.1, 'cap_percent' => 10, 'base_amount' => 100000,
        ])->assertSessionHasNoErrors();
        $term = DelayTerm::firstOrFail();
        $svc = app(ContractClaimsService::class);
        $this->assertSame(40, $svc->penalty($term)['delay_days']);
        $this->assertEquals(4000, $svc->penalty($term)['amount']);

        // An approved extension of 20 days halves the delay
        ContractClaim::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'party' => 'client', 'number' => 1, 'type' => 'time', 'claimed_days' => 20, 'approved_days' => 20, 'status' => 'approved']);
        $this->assertEquals(2000, $svc->penalty($term)['amount']);
        $this->post(route('facility.projects.delay.apply', [$this->project, $term]), ['as_of_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(2000, $this->balance('4310'));
        $this->assertEquals(-2000, $this->balance('1300'));
        $this->post(route('facility.projects.delay.apply', [$this->project, $term]), ['as_of_date' => today()->toDateString()])->assertSessionHas('error');

        // Finished 10 days after the extended date: the penalty drops to 1000 and the difference is reversed
        $term->update(['actual_completion_date' => today()->subDays(10)->toDateString()]);
        $this->post(route('facility.projects.delay.apply', [$this->project, $term]), ['as_of_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->balance('4310'));

        // The cap
        $term->update(['actual_completion_date' => null, 'rate' => 1]);
        $this->assertEquals(10000, $svc->penalty($term)['amount']);
        $this->assertTrue($svc->penalty($term)['capped']);

        // Penalty imposed on a subcontractor reduces its cost and what we owe it
        $this->post(route('facility.projects.delay.store', $this->project), [
            'party' => 'subcontractor', 'subcontract_id' => $this->sub->id, 'completion_date' => today()->subDays(5)->toDateString(), 'rate_type' => 'amount', 'rate' => 300, 'cap_percent' => 10,
        ])->assertSessionHasNoErrors();
        $subTerm = DelayTerm::where('party', 'subcontractor')->firstOrFail();
        $this->assertEquals(40000, (float) $subTerm->base_amount);
        $this->post(route('facility.projects.delay.apply', [$this->project, $subTerm]), ['as_of_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(1500, $this->balance('2100'));
        $this->assertEquals(-1500, $this->balance('5400'));
    }

    public function test_retention_release_schedule(): void
    {
        $contract = Contract::firstOrFail();
        foreach ([6000, 4000] as $i => $ret) {
            PaymentCertificate::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'party' => 'client', 'contract_id' => $contract->id,
                'kind' => 'progress', 'number' => $i + 1, 'gross_this' => $ret * 10, 'retention_amount' => $ret, 'net_amount' => $ret * 9, 'status' => 'approved']);
        }
        $this->post(route('facility.projects.retention-plans.store', $this->project), ['party' => 'client', 'milestone' => 'provisional_handover', 'percent' => 50, 'due_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.retention-plans.store', $this->project), ['party' => 'client', 'milestone' => 'final_handover', 'percent' => 60])->assertSessionHas('error');
        $this->post(route('facility.projects.retention-plans.store', $this->project), ['party' => 'client', 'milestone' => 'final_handover', 'percent' => 50, 'due_date' => today()->addYear()->toDateString()])->assertSessionHasNoErrors();
        [$p1, $p2] = RetentionReleasePlan::orderBy('id')->get()->all();

        $this->post(route('facility.projects.retention-plans.release', [$this->project, $p1]))->assertSessionHasNoErrors();
        $cert = PaymentCertificate::where('kind', 'retention_release')->firstOrFail();
        $this->assertEquals(5000, (float) $cert->net_amount);
        $this->assertSame('draft', $cert->status);
        $this->assertSame('released', $p1->fresh()->status);
        // One release draft at a time
        $this->post(route('facility.projects.retention-plans.release', [$this->project, $p2]))->assertSessionHas('error');
        $cert->update(['status' => 'approved']);
        // The last step releases all that's left
        $this->post(route('facility.projects.retention-plans.release', [$this->project, $p2]))->assertSessionHasNoErrors();
        $this->assertEquals(5000, (float) PaymentCertificate::where('kind', 'retention_release')->where('status', 'draft')->value('net_amount'));
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'claims']))->assertOk()->assertSee('الاستلام النهائي');
    }

    public function test_subcontractor_guarantees_register(): void
    {
        $this->post(route('facility.subcontractors.guarantees.store', $this->sub), [
            'type' => 'performance', 'bank_name' => 'الراجحي', 'guarantee_number' => 'LG-77', 'amount' => 2000, 'issue_date' => today()->toDateString(), 'expiry_date' => today()->addDays(20)->toDateString(),
        ])->assertSessionHasNoErrors();
        $g = SubcontractGuarantee::firstOrFail();
        $this->assertTrue($g->expires_soon);
        $this->get(route('facility.subcontractors.index'))->assertOk()->assertSee('مؤسسة البلاط')->assertSee('LG-77');
        $this->post(route('facility.subcontractors.guarantees.update', $g), ['action' => 'extend', 'expiry_date' => today()->addYear()->toDateString()])->assertSessionHasNoErrors();
        $this->assertFalse($g->fresh()->expires_soon);
        $this->post(route('facility.subcontractors.guarantees.update', $g), ['action' => 'claim'])->assertSessionHasNoErrors();
        $this->assertSame('claimed', $g->fresh()->status);
        $this->assertEquals(2000, $this->balance('1200'));
        $this->assertEquals(-2000, $this->balance('4950'));
        $this->post(route('facility.subcontractors.guarantees.update', $g), ['action' => 'return'])->assertSessionHas('error');
    }

    public function test_critical_path_and_boq_progress(): void
    {
        $mk = function (string $name, int $from, int $days) {
            $p = ProjectPhase::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'start_date' => today()->addDays($from), 'end_date' => today()->addDays($from + $days - 1), 'progress' => 0, 'weight' => 1, 'sort' => $from]);
            $p->translations()->create(['locale' => 'ar', 'name' => $name]);

            return $p;
        };
        $a = $mk('حفر', 0, 10);
        $b = $mk('قواعد', 10, 5);
        $c = $mk('عزل', 10, 3);
        $this->post(route('facility.projects.phases.links', [$this->project, $b]), ['preds' => [['predecessor_id' => $a->id, 'type' => 'FS', 'lag_days' => 2]], 'boq' => [$this->item->id]])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.phases.links', [$this->project, $c]), ['preds' => [['predecessor_id' => $a->id, 'type' => 'FS']]])->assertSessionHasNoErrors();

        $cpm = app(ContractClaimsService::class)->criticalPath($this->project);
        $this->assertFalse($cpm['cycle']);
        $this->assertEquals(today()->addDays(16)->toDateString(), $cpm['finish']->toDateString(), '10 + 2 lag + 5');
        $this->assertTrue($cpm['rows'][$a->id]['critical']);
        $this->assertTrue($cpm['rows'][$b->id]['critical']);
        $this->assertFalse($cpm['rows'][$c->id]['critical']);
        $this->assertEquals(4, $cpm['rows'][$c->id]['float']);
        $this->assertEquals(today()->addDays(12)->toDateString(), $cpm['rows'][$b->id]['es']->toDateString());

        // A loop is refused and the old links stay
        $this->post(route('facility.projects.phases.links', [$this->project, $a]), ['preds' => [['predecessor_id' => $b->id]]])->assertSessionHas('error');
        $this->assertSame(0, \App\Models\PhaseDependency::where('phase_id', $a->id)->count());
        $this->assertSame(1, \App\Models\PhaseDependency::where('phase_id', $b->id)->count());

        // Progress from the certified quantities of the phase's BOQ lines
        $cert = PaymentCertificate::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'party' => 'client', 'kind' => 'progress', 'number' => 1, 'gross_this' => 40000, 'net_amount' => 40000, 'status' => 'approved']);
        PaymentCertificateItem::create(['payment_certificate_id' => $cert->id, 'boq_item_id' => $this->item->id, 'previous_qty' => 0, 'cumulative_qty' => 40, 'this_qty' => 40, 'unit_rate' => 1000, 'amount_this' => 40000]);
        $this->post(route('facility.projects.phases.sync', $this->project))->assertSessionHasNoErrors();
        $this->assertSame(40, (int) $b->fresh()->progress);
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'schedule']))->assertOk()->assertSee('المسار الحرج')->assertSee('حرجة');
    }

    public function test_gantt_chart_shows_logic_dates_critical_phases_and_task_deadlines(): void
    {
        $mk = function (string $name, int $from, int $days) {
            $p = ProjectPhase::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'start_date' => today()->addDays($from), 'end_date' => today()->addDays($from + $days - 1), 'progress' => 30, 'weight' => 1, 'sort' => $from]);
            $p->translations()->create(['locale' => 'ar', 'name' => $name]);

            return $p;
        };
        $a = $mk('حفر الموقع', 0, 10);
        $b = $mk('صب القواعد', 10, 5);
        $c = $mk('عزل مائي', 10, 3);
        $this->post(route('facility.projects.phases.links', [$this->project, $b]), ['preds' => [['predecessor_id' => $a->id, 'type' => 'FS']]])->assertSessionHasNoErrors();
        $this->post(route('facility.projects.phases.links', [$this->project, $c]), ['preds' => [['predecessor_id' => $a->id, 'type' => 'SS', 'lag_days' => 3]]])->assertSessionHasNoErrors();
        $task = \App\Models\Task::create(['product_id' => $this->project->id, 'deadline' => today()->addDays(7), 'created_by' => $this->user->id, 'status' => 'pending', 'priority' => 'medium']);

        $cpm = app(ContractClaimsService::class)->criticalPath($this->project);
        // SS + 3: the insulation may start on day 3 and has float until the project end (day 15)
        $this->assertEquals(today()->addDays(3)->toDateString(), $cpm['rows'][$c->id]['es']->toDateString());
        $this->assertEquals(9, $cpm['rows'][$c->id]['float']);
        $this->assertTrue($cpm['rows'][$b->id]['critical']);

        $html = $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'schedule']))->assertOk()
            ->assertSee('مخطط جانت')->assertSee('صب القواعد')->assertSee('id="gantt"', false)
            ->assertSee(route('facility.tasks.show', $task), false)
            ->getContent();
        // Two critical bars (excavation, footings), the insulation bar is not critical and shows its float
        $this->assertSame(2, substr_count($html, 'rounded bg-red-500" style="top:21px'));
        $this->assertStringContainsString('border-dashed border-indigo-400" style="top:27px', $html);

        // Another company cannot open the schedule
        $other = $this->makeFacilityUser();
        $this->actingAs($other)->get(route('facility.projects.commercial', [$this->project, 'tab' => 'schedule']))->assertDontSee('صب القواعد');
    }
}

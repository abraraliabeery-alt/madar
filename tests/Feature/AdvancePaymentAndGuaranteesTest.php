<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BankGuarantee;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\BankGuaranteeService;
use App\Services\ContractingService;
use App\Services\ContractService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الدفعة المقدمة (التزام يسترد من المستخلصات) والضمانات البنكية. */
class AdvancePaymentAndGuaranteesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private Product $project;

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
        // The facility became a contractor after it was created: forget the cached answer
        (new \ReflectionProperty(\App\Support\ContractingLedger::class, 'isContractor'))->setValue(null, []);
        \App\Support\ContractingLedger::ensureAll($this->facility->id);

        $this->project = new Product();
        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->project->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->user->id, 'city_id' => $cityId, 'is_active' => true]);
        $this->project->save();
        $item = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 100, 'unit_rate' => 1000, 'sort' => 1]);
        $item->translations()->create(['locale' => 'ar', 'description' => 'خرسانة']);
    }

    private function balance(string $code): float
    {
        $account = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', $code)->firstOrFail();
        $e = AccountingEntry::where('account_id', $account->id);
        $dr = (float) (clone $e)->where('entry_type', 'debit')->sum('amount');
        $cr = (float) (clone $e)->where('entry_type', 'credit')->sum('amount');

        return round($account->normal_balance === 'debit' ? $dr - $cr : $cr - $dr, 2);
    }

    private function makeContract(array $extra = []): Contract
    {
        return app(ContractService::class)->createContract(array_merge([
            'contract_type' => 'execution', 'product_id' => $this->project->id, 'facility_id' => $this->facility->id,
            'owner_id' => $this->user->id, 'client_name' => 'أمانة', 'created_by' => $this->user->id, 'status' => 'active',
            'start_date' => today()->toDateString(), 'total_amount' => 100000, 'deposit_amount' => 10000,
            'advance_rate' => 10, 'advance_recovery_rate' => 5, 'is_active' => 1, 'is_verified' => 0,
            'total_installments' => 1, 'paid_installments' => 0, 'late_fee_rate' => 0, 'late_fee_amount' => 0, 'early_payment_discount' => 0,
        ], $extra));
    }

    public function test_advance_is_a_liability_recovered_from_certificates(): void
    {
        $svc = app(ContractingService::class);
        $contract = $this->makeContract();
        $item = BoqItem::where('product_id', $this->project->id)->first();

        // The draft advance invoice carries VAT and posts nothing yet
        $draft = Invoice::where('contract_id', $contract->id)->where('invoice_type', 'down_payment')->firstOrFail();
        $this->assertEquals(11500, (float) $draft->net_amount);
        $this->assertSame('draft', $draft->status);

        $this->post(route('facility.projects.advance-invoice', [$this->project, $contract]))->assertSessionHas('success');
        $this->assertSame('sent', $draft->fresh()->status);
        $this->assertEquals(10000, $this->balance('2130'));       // advances from clients — not revenue
        $this->assertEquals(0, $this->balance('4300'));
        $this->assertEquals(1500, $this->balance('2110'));        // VAT due on the advance when invoiced

        // Certificate 1: 40,000 gross − 10% retention − 5% advance = 34,000
        $c1 = $svc->createClientCertificate($this->project, $contract, [$item->id => 40], 10, null, null);
        $this->assertEquals(2000, (float) $c1->advance_recovery);
        $this->assertEquals(34000, (float) $c1->net_amount);
        $svc->approve($c1);
        $this->assertEquals(40000, $this->balance('4300'));       // full gross is revenue
        $this->assertEquals(8000, $this->balance('2130'));
        $this->assertEquals(1500 + 5100, $this->balance('2110')); // VAT on the net billed, not on the advance twice

        // Last certificate completes the contract: it recovers everything left (8,000), not just 5%
        $c2 = $svc->createClientCertificate($this->project, $contract, [$item->id => 100], 10, null, null);
        $this->assertEquals(8000, (float) $c2->advance_recovery);
        $svc->approve($c2);
        $this->assertEquals(0, $this->balance('2130'));
        $this->assertEquals(100000, $this->balance('4300'));
        $status = $svc->advanceStatus($contract->fresh());
        $this->assertEquals(10000, $status['recovered']);
        $this->assertEquals(0, $status['outstanding']);

        // An advance already recovered can't be cancelled from under the certificates
        $this->expectException(\DomainException::class);
        $draft->fresh()->cancel('test');
    }

    public function test_cancelling_a_certificate_invoice_reverses_the_recovery(): void
    {
        $svc = app(ContractingService::class);
        $contract = $this->makeContract();
        $svc->issueAdvanceInvoice($contract);
        $item = BoqItem::where('product_id', $this->project->id)->first();
        $cert = $svc->approve($svc->createClientCertificate($this->project, $contract, [$item->id => 20], 10, null, null));
        $this->assertEquals(9000, $this->balance('2130'));

        $cert->invoice->cancel('wrong quantities');
        $this->assertEquals(10000, $this->balance('2130'));
        $this->assertSame('draft', $cert->fresh()->status);
    }

    public function test_contract_form_sets_the_advance_from_rate_and_cap(): void
    {
        $this->post(route('facility.contracts.store'), [
            'product_id' => $this->project->id, 'contract_type' => 'execution', 'client_name' => 'وزارة',
            'start_date' => today()->toDateString(), 'total_amount' => 2000000, 'advance_rate' => 10, 'advance_cap' => 150000,
        ])->assertSessionHasNoErrors();
        $contract = Contract::where('product_id', $this->project->id)->latest('id')->firstOrFail();
        $this->assertEquals(150000, (float) $contract->deposit_amount);
        $this->assertEquals(150000, (float) Invoice::where('contract_id', $contract->id)->where('invoice_type', 'down_payment')->value('amount'));
    }

    public function test_guarantee_lifecycle_and_margin_accounting(): void
    {
        $contract = $this->makeContract();
        $this->post(route('facility.guarantees.store'), [
            'type' => 'performance', 'bank_name' => 'مصرف الراجحي', 'guarantee_number' => 'LG-1', 'contract_id' => $contract->id,
            'base_amount' => 100000, 'rate' => 5, 'amount' => 5000, 'issue_date' => today()->toDateString(),
            'expiry_date' => today()->addDays(10)->toDateString(), 'cash_margin' => 1000, 'commission' => 150,
        ])->assertSessionHas('success');
        $g = BankGuarantee::where('facility_id', $this->facility->id)->firstOrFail();
        $this->assertEquals($this->project->id, $g->product_id);
        $this->assertEquals(1000, $this->balance('1150'));
        $this->assertEquals(150, $this->balance('5650'));
        $this->assertSame(1, BankGuarantee::expiringWithin(30)->count());

        $this->get(route('facility.guarantees.index'))->assertOk()->assertSeeText('مصرف الراجحي');
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'advance']))->assertOk()->assertSeeText('LG-1');

        $this->post(route('facility.guarantees.extend', $g), ['expiry_date' => today()->addDays(90)->toDateString(), 'commission' => 50])->assertSessionHas('success');
        $this->assertSame(0, BankGuarantee::expiringWithin(30)->count());
        $this->post(route('facility.guarantees.release', $g))->assertSessionHas('success');
        $this->assertSame('released', $g->fresh()->status);
        $this->assertEquals(0, $this->balance('1150'));
        $this->assertCount(2, $g->fresh()->history);
    }

    public function test_advance_guarantee_release_waits_for_recovery_and_claim_posts_the_loss(): void
    {
        $contract = $this->makeContract();
        app(ContractingService::class)->issueAdvanceInvoice($contract);
        $svc = app(BankGuaranteeService::class);
        $adv = $svc->create($this->facility->id, ['type' => 'advance_payment', 'bank_name' => 'SNB', 'contract_id' => $contract->id, 'amount' => 10000]);
        $this->post(route('facility.guarantees.release', $adv))->assertSessionHas('error');
        $this->assertSame('active', $adv->fresh()->status);

        $bid = $svc->create($this->facility->id, ['type' => 'bid', 'bank_name' => 'SNB', 'amount' => 2000, 'cash_margin' => 500]);
        $svc->claim($bid);
        $this->assertEquals(2000, $this->balance('5660'));
        $this->assertEquals(1500, $this->balance('2160'));
        $this->assertEquals(0, $this->balance('1150'));
    }
}

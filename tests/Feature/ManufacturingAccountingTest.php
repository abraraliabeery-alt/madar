<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BusinessActivity;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\SampleOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Money side of the factory: priced materials hit the ledger, and a paid sample becomes a real invoice. */
class ManufacturingAccountingTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(): User
    {
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        FacilityAccess::ensureCatalog();

        return $user;
    }

    private function orderInProduction(User $user): WorkOrder
    {
        $this->actingAs($user)->post(route('facility.workorders.store'), ['title' => 'أبواب', 'priority' => 'normal', 'items' => [['description' => 'باب', 'quantity' => 5]]]);
        $o = WorkOrder::latest('id')->firstOrFail();
        foreach (['release', 'start'] as $a) {
            $this->actingAs($user)->post(route('facility.workorders.transition', $o), ['action' => $a]);
        }

        return $o->fresh();
    }

    private function stock(int $facilityId, string $description, float $qty, string $unit = 'متر'): void
    {
        InventoryMovement::create(['facility_id' => $facilityId, 'description' => $description, 'unit' => $unit, 'quantity' => $qty, 'type' => 'in', 'reason' => 'receipt']);
    }

    private function journalOf(string $type, int $id): ?JournalEntry
    {
        return JournalEntry::where('reference_type', $type)->where('reference_id', $id)->first();
    }

    private function assertBalancedJournal(?JournalEntry $journal): void
    {
        $this->assertNotNull($journal);
        $lines = AccountingEntry::where('journal_entry_id', $journal->id)->get();
        $this->assertGreaterThanOrEqual(2, $lines->count());
        $this->assertEquals(
            round($lines->where('entry_type', 'debit')->sum('amount'), 2),
            round($lines->where('entry_type', 'credit')->sum('amount'), 2)
        );
    }

    public function test_priced_issue_posts_stock_out_and_priced_return_brings_it_back(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $this->stock($facilityId, 'خشب بلوط', 100);
        $o = $this->orderInProduction($user);

        $this->actingAs($user)->post(route('facility.workorders.materials', $o), [
            'move' => 'issue', 'description' => 'خشب بلوط', 'unit' => 'متر', 'quantity' => 10, 'unit_cost' => 25,
        ])->assertSessionHasNoErrors();

        $movement = InventoryMovement::latest('id')->firstOrFail();
        $journal = $this->journalOf('inventory_movement', $movement->id);
        $this->assertBalancedJournal($journal);
        $this->assertDatabaseHas('accounting_entries', ['journal_entry_id' => $journal->id, 'entry_type' => 'debit', 'amount' => 250]);
        $this->assertDatabaseHas('chart_of_accounts', ['facility_id' => $facilityId, 'account_code' => '1500']);
        $this->assertDatabaseHas('chart_of_accounts', ['facility_id' => $facilityId, 'account_code' => '5200']);

        // a return is valued at the average issue cost of this order — no guesswork
        $this->actingAs($user)->post(route('facility.workorders.materials', $o), [
            'move' => 'return', 'description' => 'خشب بلوط', 'unit' => 'متر', 'quantity' => 4,
        ])->assertSessionHasNoErrors();
        $back = InventoryMovement::latest('id')->firstOrFail();
        $this->assertEquals(25, (float) $back->unit_cost);
        $journal2 = $this->journalOf('inventory_movement', $back->id);
        $this->assertBalancedJournal($journal2);
        $this->assertDatabaseHas('accounting_entries', ['journal_entry_id' => $journal2->id, 'entry_type' => 'debit', 'amount' => 100]);
    }

    public function test_unpriced_moves_stay_stock_only(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $this->stock($facilityId, 'مفصلات', 20, 'حبة');
        $o = $this->orderInProduction($user);

        $this->actingAs($user)->post(route('facility.workorders.materials', $o), [
            'move' => 'issue', 'description' => 'مفصلات', 'unit' => 'حبة', 'quantity' => 5,
        ])->assertSessionHasNoErrors();

        $movement = InventoryMovement::latest('id')->firstOrFail();
        $this->assertNull($this->journalOf('inventory_movement', $movement->id));
    }

    public function test_a_paid_sample_is_invoiced_when_finance_approves_its_cost(): void
    {
        $user = $this->factoryOwner();
        $this->actingAs($user)->post(route('facility.samples.store'), ['title' => 'عينة باب', 'client_name' => 'عميل أ', 'cost' => 500])->assertSessionHasNoErrors();
        $sample = SampleOrder::latest('id')->firstOrFail();

        $act = fn (string $action) => $this->actingAs($user)->post(route('facility.samples.transition', $sample), ['action' => $action]);
        $act('submit');
        $this->assertSame('pending_finance', $sample->fresh()->status);
        $this->assertSame(0, Invoice::count());                                  // nothing billed yet

        $act('finance_approve');
        $sample = $sample->fresh();
        $invoice = $sample->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame('sale', $invoice->invoice_type);
        $this->assertSame('sent', $invoice->status);
        $this->assertSame('عميل أ', $invoice->buyer_name);
        $this->assertEquals(500, (float) $invoice->amount);
        $this->assertEquals(75, (float) $invoice->tax_amount);                   // standard VAT from the company's rates
        $this->assertEquals(575, (float) $invoice->net_amount);

        $journal = $this->journalOf('invoice', $invoice->id);
        $this->assertBalancedJournal($journal);                                  // receivable 575 = revenue 500 + VAT 75
        $this->actingAs($user)->get(route('facility.samples.show', $sample))->assertSee($invoice->invoice_number);
    }

    public function test_a_free_sample_is_never_invoiced(): void
    {
        $user = $this->factoryOwner();
        $this->actingAs($user)->post(route('facility.samples.store'), ['title' => 'عينة مجانية', 'client_name' => 'عميل ب', 'is_free' => 1, 'cost' => 999])->assertSessionHasNoErrors();
        $sample = SampleOrder::latest('id')->firstOrFail();

        $this->actingAs($user)->post(route('facility.samples.transition', $sample), ['action' => 'submit']);
        $this->assertSame('sent_to_factory', $sample->fresh()->status);          // free skips finance entirely
        $this->assertSame(0, Invoice::count());
        $this->assertNull($sample->fresh()->invoice_id);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\BusinessActivity;
use App\Models\ChartOfAccount;
use App\Models\DeliveryNote;
use App\Models\Role;
use App\Models\SampleOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CashFlowStatementService;
use App\Services\JournalService;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Fixes from the review of the factory, activities and Saudi-compliance work. */
class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(): User
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $facility->update(['owner_user_id' => $user->id]);
        $facility->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        FacilityAccess::ensureCatalog();
        if (!ChartOfAccount::where('facility_id', $facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($facility->id, $user->id);
        }
        foreach (['عميل أ', 'عميل'] as $cn) {
            \App\Models\Quote::create(['facility_id' => $facility->id, 'created_by' => $user->id, 'quote_number' => 'Q-T-' . uniqid(), 'title' => 't', 'client_name' => $cn, 'status' => 'sent']);
        }

        return $user;
    }

    private function member(User $owner, array $permissions): User
    {
        $facility = $owner->facilities()->first();
        $role = Role::create(['facility_id' => $facility->id, 'name' => 'r' . uniqid(), 'is_active' => true, 'project_scope' => 'all']);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', $permissions)->pluck('id'));
        $user = $this->makeUser('member');
        $user->facilities()->attach($facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $user->id, 'facility_id' => $facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        FacilityAccess::flush();

        return $user;
    }

    private function sample(User $user, array $over = []): SampleOrder
    {
        $this->actingAs($user)->post(route('facility.samples.store'), $over + ['title' => 'عينة باب', 'client_name' => 'عميل أ', 'cost' => 500])->assertSessionHasNoErrors();

        return SampleOrder::where('facility_id', $user->facilities()->first()->id)->latest('id')->firstOrFail();
    }

    private function act(User $user, SampleOrder $s, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->post(route('facility.samples.transition', $s), ['action' => $action, 'note' => $note]);
    }

    private function completedWorkOrder(User $user, float $qty = 5): WorkOrder
    {
        $facilityId = $user->facilities()->first()->id;
        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'title' => 'أبواب', 'client_name' => 'عميل أ', 'priority' => 'normal',
            'items' => [['description' => 'باب', 'unit' => 'حبة', 'quantity' => $qty]],
        ])->assertSessionHasNoErrors();
        $o = WorkOrder::where('facility_id', $facilityId)->latest('id')->firstOrFail();
        $act = fn (string $action) => $this->actingAs($user)->post(route('facility.workorders.transition', $o), ['action' => $action]);
        $act('release');
        $act('start');
        $this->actingAs($user)->post(route('facility.workorders.production', $o), ['item_id' => $o->items()->first()->id, 'quantity' => $qty]);
        $act('to_quality');
        $act('quality_pass');

        return $o->fresh('items');
    }

    // ================================================================= 1. inventory is a current asset

    public function test_inventory_is_a_current_asset_in_the_balance_sheet_and_working_capital_in_cash_flow(): void
    {
        $user = $this->factoryOwner();
        $f = $user->facilities()->first()->id;
        ChartOfAccount::ensure($f, '1500', 'المخزون', 'Inventory', 'asset', 'current_asset', 'debit');
        ChartOfAccount::ensure($f, '1530', 'آليات', 'Machinery', 'asset', 'fixed_asset', 'debit');
        $date = now()->toDateString();
        JournalService::postLines($f, $date, 'stock', [['account_code' => '1500', 'debit' => 1000], ['account_code' => '1100', 'credit' => 1000]]);
        JournalService::postLines($f, $date, 'machine', [['account_code' => '1530', 'debit' => 4000], ['account_code' => '1100', 'credit' => 4000]]);

        $res = $this->actingAs($user)->get(route('facility.accounting.reports.balance-sheet', ['as_of_date' => $date]))->assertOk();
        $current = collect($res->viewData('currentAssets'))->pluck('raw', 'account_name');
        $fixed = collect($res->viewData('fixedAssets'))->pluck('raw', 'account_name');
        $this->assertEquals(1000, $current['المخزون'] ?? null);
        $this->assertArrayNotHasKey('المخزون', $fixed->all());
        $this->assertEquals(4000, $fixed['آليات'] ?? null);

        $cf = app(CashFlowStatementService::class)->statement($f, now()->startOfYear()->toDateString(), $date);
        // only the machine is investing; the stock bought is working capital
        $this->assertEquals(-4000, $cf['investing_cash_flow']);
        $this->assertEquals(-1000, $cf['operating_cash_flow']);
    }

    // ================================================================= 2. fiscal year in the balance sheet

    public function test_balance_sheet_splits_earnings_by_the_company_fiscal_year(): void
    {
        $user = $this->factoryOwner();
        $facility = $user->facilities()->first();
        $facility->update(['fiscal_year_start_month' => 7]);
        $f = $facility->id;
        foreach ([['2025-07-01', '2026-06-30'], ['2026-07-01', '2027-06-30']] as $i => [$s, $e]) {
            AccountingPeriod::create(['period_name' => 'FY' . $i, 'start_date' => $s, 'end_date' => $e, 'period_type' => 'yearly',
                'status' => 'open', 'is_current' => $i === 1, 'facility_id' => $f, 'created_by' => $user->id]);
        }
        $post = fn ($amt, $date) => JournalService::postLines($f, $date, 't', [['account_code' => '1300', 'debit' => $amt], ['account_code' => '4100', 'credit' => $amt]]);
        $post(1000, '2026-03-15');   // fiscal 2025/26 (calendar 2026)
        $post(300, '2026-08-01');    // fiscal 2026/27

        $res = $this->actingAs($user)->get(route('facility.accounting.reports.balance-sheet', ['as_of_date' => '2026-09-30']))->assertOk();
        $equity = collect($res->viewData('equity'))->pluck('raw', 'account_name');
        $this->assertEquals(1000, $equity[__('أرباح سنوات سابقة لم تقفل بعد')] ?? null);
        $this->assertEquals(300, $equity[__('صافي ربح (خسارة) العام الحالي')] ?? null);
    }

    // ================================================================= 3. sample cost controls

    public function test_an_invoiced_sample_keeps_its_cost_and_a_new_cost_goes_back_to_finance(): void
    {
        $owner = $this->factoryOwner();
        $s = $this->sample($owner);
        foreach (['submit', 'finance_approve', 'start', 'ready', 'handover', 'present'] as $a) {
            $this->act($owner, $s, $a)->assertSessionHasNoErrors();
        }
        $this->act($owner, $s, 'customer_changes', 'لون آخر')->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertNotNull($s->invoice_id);
        $this->assertSame('needs_change', $s->status);

        $base = ['title' => 'عينة باب', 'client_name' => 'عميل أ'];
        $this->actingAs($owner)->put(route('facility.samples.update', $s), $base + ['cost' => 900])->assertSessionHasErrors('cost');
        $this->actingAs($owner)->put(route('facility.samples.update', $s), $base + ['cost' => 500, 'is_free' => 1])->assertSessionHasErrors('cost');
        $this->assertEquals(500, (float) $s->fresh()->cost);
        // other fields stay editable
        $this->actingAs($owner)->put(route('facility.samples.update', $s), ['title' => 'عينة باب بني', 'client_name' => 'عميل أ', 'cost' => 500])->assertSessionHasNoErrors();
        $this->assertSame('عينة باب بني', $s->fresh()->title);

        // a free sample that gets a cost during changes is not reworked before finance approves it
        $free = $this->sample($owner, ['is_free' => 1, 'cost' => 0]);
        foreach (['submit', 'start', 'ready', 'handover', 'present'] as $a) {
            $this->act($owner, $free, $a)->assertSessionHasNoErrors();
        }
        $this->act($owner, $free, 'customer_changes', 'أكبر')->assertSessionHasNoErrors();
        $this->actingAs($owner)->put(route('facility.samples.update', $free), ['title' => 'عينة', 'client_name' => 'عميل أ', 'cost' => 250])->assertSessionHasNoErrors();
        $this->act($owner, $free, 'rework')->assertSessionHasNoErrors();
        $this->assertSame('pending_finance', $free->fresh()->status);
    }

    public function test_only_cost_approvers_can_mark_a_sample_free(): void
    {
        $owner = $this->factoryOwner();
        $sales = $this->member($owner, ['samples.view', 'samples.edit']);
        $this->actingAs($sales)->post(route('facility.samples.store'), ['title' => 'x', 'client_name' => 'y', 'is_free' => 1])->assertSessionHasErrors('is_free');
        $this->assertSame(0, SampleOrder::count());

        $finance = $this->member($owner, ['samples.view', 'samples.edit', 'samples.finance']);
        $this->actingAs($finance)->post(route('facility.samples.store'), ['title' => 'x', 'client_name' => 'y', 'is_free' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, SampleOrder::where('is_free', true)->count());
    }

    public function test_finance_and_factory_are_notified_when_it_is_their_turn(): void
    {
        $owner = $this->factoryOwner();
        $sales = $this->member($owner, ['samples.view', 'samples.edit']);
        $finance = $this->member($owner, ['samples.view', 'samples.finance']);
        $factory = $this->member($owner, ['samples.view', 'samples.factory']);
        $stranger = $this->factoryOwner();   // another company

        $s = $this->sample($sales);
        $this->act($sales, $s, 'submit')->assertSessionHasNoErrors();
        $this->assertSame(1, $finance->unreadNotifications()->count());
        $this->assertStringContainsString($s->number, $finance->unreadNotifications()->first()->data['message']);
        $this->assertSame(0, $factory->unreadNotifications()->count());
        $this->assertSame(0, $sales->unreadNotifications()->count());

        $this->act($finance, $s, 'finance_approve')->assertSessionHasNoErrors();
        $this->assertSame(1, $factory->unreadNotifications()->count());
        $this->assertSame(0, $stranger->unreadNotifications()->count());
    }

    // ================================================================= 4. concurrent material issue

    public function test_issue_still_refuses_more_than_stock(): void
    {
        $owner = $this->factoryOwner();
        $f = $owner->facilities()->first()->id;
        \App\Models\InventoryMovement::create(['facility_id' => $f, 'description' => 'خشب', 'unit' => 'متر', 'quantity' => 10, 'type' => 'in', 'reason' => 'receipt']);
        $this->actingAs($owner)->post(route('facility.workorders.store'), ['title' => 'أبواب', 'priority' => 'normal', 'items' => [['description' => 'باب', 'quantity' => 1]]]);
        $o = WorkOrder::latest('id')->firstOrFail();
        foreach (['release', 'start'] as $a) {
            $this->actingAs($owner)->post(route('facility.workorders.transition', $o), ['action' => $a]);
        }
        $issue = fn ($q) => $this->actingAs($owner)->post(route('facility.workorders.materials', $o), ['move' => 'issue', 'description' => 'خشب', 'unit' => 'متر', 'quantity' => $q]);
        $issue(7)->assertSessionHasNoErrors();
        $issue(4)->assertSessionHasErrors('quantity');
        $issue(3)->assertSessionHasNoErrors();
    }

    // ================================================================= 6. deliveries

    public function test_delivery_lines_must_belong_to_the_chosen_work_order(): void
    {
        $owner = $this->factoryOwner();
        $a = $this->completedWorkOrder($owner);
        $b = $this->completedWorkOrder($owner);
        $this->actingAs($owner)->post(route('facility.deliveries.store'), [
            'work_order_id' => $a->id, 'client_name' => 'عميل',
            'items' => [['work_order_item_id' => $b->items->first()->id, 'description' => 'باب', 'unit' => 'حبة', 'quantity' => 1]],
        ])->assertSessionHasErrors('items.0');
        $this->assertSame(0, DeliveryNote::count());
    }

    public function test_cancelling_a_dispatched_note_gives_the_quantity_back(): void
    {
        $owner = $this->factoryOwner();
        $wo = $this->completedWorkOrder($owner, 5);
        $line = $wo->items->first();
        $this->actingAs($owner)->post(route('facility.deliveries.store'), [
            'work_order_id' => $wo->id, 'client_name' => 'عميل',
            'items' => [['work_order_item_id' => $line->id, 'description' => 'باب', 'unit' => 'حبة', 'quantity' => 3]],
        ])->assertSessionHasNoErrors();
        $note = DeliveryNote::latest('id')->firstOrFail();
        $go = fn ($action, $extra = []) => $this->actingAs($owner)->post(route('facility.deliveries.transition', $note), ['action' => $action] + $extra);

        $go('dispatch')->assertSessionHasNoErrors();
        $this->assertEquals(3, (float) $line->fresh()->delivered_qty);
        $go('cancel')->assertSessionHasErrors('note');
        $go('cancel', ['note' => 'رجعت البضاعة'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $note->fresh()->status);
        $this->assertEquals(0, (float) $line->fresh()->delivered_qty);

        // a delivered note can no longer be cancelled
        $this->actingAs($owner)->post(route('facility.deliveries.store'), [
            'work_order_id' => $wo->id, 'client_name' => 'عميل',
            'items' => [['work_order_item_id' => $line->id, 'description' => 'باب', 'unit' => 'حبة', 'quantity' => 5]],
        ])->assertSessionHasNoErrors();
        $note = DeliveryNote::latest('id')->firstOrFail();
        $go = fn ($action, $extra = []) => $this->actingAs($owner)->post(route('facility.deliveries.transition', $note), ['action' => $action] + $extra);
        $go('dispatch')->assertSessionHasNoErrors();
        $go('deliver', ['received_by' => 'أحمد'])->assertSessionHasNoErrors();
        $go('cancel', ['note' => 'x'])->assertSessionHasErrors('action');
        $this->assertEquals(5, (float) $line->fresh()->delivered_qty);
    }

    // ================================================================= 6. activity lookups

    public function test_activity_lookup_is_read_once_per_company_instance(): void
    {
        $owner = $this->factoryOwner();
        $facility = $owner->facilities()->first();
        DB::enableQueryLog();
        $this->assertTrue($facility->hasActivity('manufacturing'));
        $this->assertFalse($facility->hasActivity('showroom'));
        $this->assertTrue($facility->hasActivity('manufacturing'));
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        $facility->activities()->detach();
        $facility->forgetActivities();
        $this->assertFalse($facility->hasActivity('manufacturing'));
    }
}

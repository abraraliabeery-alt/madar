<?php

namespace Tests\Feature;

use App\Models\BusinessActivity;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Issuing factory materials to work orders: stock is deducted, returns and remnants come back. */
class FactoryStockTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(): User
    {
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        FacilityAccess::ensureCatalog();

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

    private function orderInProduction(User $user): WorkOrder
    {
        $this->actingAs($user)->post(route('facility.workorders.store'), ['title' => 'أبواب', 'priority' => 'normal', 'items' => [['description' => 'باب', 'quantity' => 5]]]);
        $o = WorkOrder::latest('id')->firstOrFail();
        foreach (['release', 'start'] as $a) {
            $this->actingAs($user)->post(route('facility.workorders.transition', $o), ['action' => $a]);
        }

        return $o->fresh();
    }

    private function stock(int $facilityId, string $description, float $qty, ?string $unit = 'متر', ?int $warehouseId = null): void
    {
        InventoryMovement::create(['facility_id' => $facilityId, 'warehouse_id' => $warehouseId, 'description' => $description, 'unit' => $unit, 'quantity' => $qty, 'type' => 'in', 'reason' => 'receipt']);
    }

    private function balance(int $facilityId, string $description, ?int $warehouseId = null): float
    {
        return (float) InventoryMovement::where('facility_id', $facilityId)->where('description', $description)
            ->when($warehouseId === null, fn ($q) => $q->whereNull('warehouse_id'), fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('sum(case when type = "in" then quantity else -quantity end) as s')->value('s');
    }

    private function move(User $user, WorkOrder $o, string $move, string $description, $qty, array $extra = [])
    {
        return $this->actingAs($user)->post(route('facility.workorders.materials', $o), ['move' => $move, 'description' => $description, 'quantity' => $qty] + $extra);
    }

    public function test_issuing_material_deducts_stock_and_keeps_a_trace(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $this->stock($facilityId, 'خشب بلوط', 100);
        $o = $this->orderInProduction($user);

        $this->move($user, $o, 'issue', 'خشب بلوط', 30, ['unit' => 'متر'])->assertSessionHasNoErrors();
        $this->assertEquals(70, $this->balance($facilityId, 'خشب بلوط'));
        $m = $o->materials()->firstOrFail();
        $this->assertSame('out', $m->type);
        $this->assertSame('issue', $m->reason);
        $this->assertSame($user->id, $m->created_by);
        $this->actingAs($user)->get(route('facility.workorders.show', $o))->assertSee('خشب بلوط');
    }

    public function test_you_cannot_issue_more_than_the_stock_or_before_production(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $this->stock($facilityId, 'مفصلات', 10, 'حبة');
        $o = $this->orderInProduction($user);

        $this->move($user, $o, 'issue', 'مفصلات', 11, ['unit' => 'حبة'])->assertSessionHasErrors('quantity');
        $this->move($user, $o, 'issue', 'صمغ غير موجود', 1, ['unit' => 'حبة'])->assertSessionHasErrors('quantity');
        $this->move($user, $o, 'issue', 'مفصلات', 10, ['unit' => 'حبة'])->assertSessionHasNoErrors();
        $this->move($user, $o, 'issue', 'مفصلات', 0.5, ['unit' => 'حبة'])->assertSessionHasErrors('quantity');
        $this->assertEquals(0, $this->balance($facilityId, 'مفصلات'));

        // a draft order can't take material
        $this->actingAs($user)->post(route('facility.workorders.store'), ['title' => 'مسودة', 'priority' => 'normal', 'items' => [['description' => 'a', 'quantity' => 1]]]);
        $draft = WorkOrder::latest('id')->firstOrFail();
        $this->stock($facilityId, 'حديد', 50, 'طن');
        $this->move($user, $draft, 'issue', 'حديد', 5, ['unit' => 'طن'])->assertSessionHasErrors('move');
        $this->assertEquals(50, $this->balance($facilityId, 'حديد'));
    }

    public function test_returns_and_remnants_come_back_but_never_more_than_was_issued(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $this->stock($facilityId, 'خشب', 100);
        $o = $this->orderInProduction($user);

        $this->move($user, $o, 'return', 'خشب', 5, ['unit' => 'متر'])->assertSessionHasErrors('quantity');   // nothing issued yet
        $this->move($user, $o, 'issue', 'خشب', 40, ['unit' => 'متر']);
        $this->move($user, $o, 'return', 'خشب', 41, ['unit' => 'متر'])->assertSessionHasErrors('quantity');
        $this->move($user, $o, 'return', 'خشب', 10, ['unit' => 'متر'])->assertSessionHasNoErrors();
        $this->assertEquals(70, $this->balance($facilityId, 'خشب'));

        $this->move($user, $o, 'remnant', 'خشب', 31, ['unit' => 'متر'])->assertSessionHasErrors('quantity');
        $this->move($user, $o, 'remnant', 'خشب', 30, ['unit' => 'متر'])->assertSessionHasNoErrors();
        $this->assertEquals(100, $this->balance($facilityId, 'خشب'));
        $this->assertSame('remnant', $o->materials()->latest('id')->first()->reason);
        $this->move($user, $o, 'return', 'خشب', 1, ['unit' => 'متر'])->assertSessionHasErrors('quantity');   // all 40 came back
    }

    public function test_material_work_needs_the_factory_permission_and_is_isolated_per_company(): void
    {
        $owner = $this->factoryOwner();
        $facilityId = $owner->facilities()->first()->id;
        $this->stock($facilityId, 'دهان', 20, 'لتر');
        $o = $this->orderInProduction($owner);
        $viewer = $this->member($owner, ['workorders.view']);
        $shop = $this->member($owner, ['workorders.view', 'workorders.factory']);

        $this->move($viewer, $o, 'issue', 'دهان', 5, ['unit' => 'لتر'])->assertRedirect();
        $this->assertEquals(20, $this->balance($facilityId, 'دهان'));
        $this->move($shop, $o, 'issue', 'دهان', 5, ['unit' => 'لتر'])->assertSessionHasNoErrors();

        // another company can neither see the order nor touch its stock
        $other = $this->factoryOwner();
        $otherId = $other->facilities()->first()->id;
        $this->stock($otherId, 'دهان', 3, 'لتر');
        $this->move($other, $o, 'issue', 'دهان', 1, ['unit' => 'لتر'])->assertNotFound();
        $this->assertEquals(15, $this->balance($facilityId, 'دهان'));
        $this->assertEquals(3, $this->balance($otherId, 'دهان'));

        // and its own order works on its own stock only
        $o2 = $this->orderInProduction($other);
        $this->move($other, $o2, 'issue', 'دهان', 4, ['unit' => 'لتر'])->assertSessionHasErrors('quantity'); // has only 3
    }

    public function test_stock_is_checked_inside_the_chosen_warehouse(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $wh = \App\Models\Warehouse::create(['facility_id' => $facilityId, 'code' => 'W1', 'is_active' => true]);
        $wh->translations()->create(['locale' => 'ar', 'name' => 'مستودع المصنع']);
        $this->stock($facilityId, 'رخام', 50, 'م2', $wh->id);          // 50 in the factory store
        $this->stock($facilityId, 'رخام', 5, 'م2');                    // 5 in the main store
        $o = $this->orderInProduction($user);

        $this->move($user, $o, 'issue', 'رخام', 10, ['unit' => 'م2'])->assertSessionHasErrors('quantity');           // main store has 5 only
        $this->move($user, $o, 'issue', 'رخام', 10, ['unit' => 'م2', 'warehouse_id' => $wh->id])->assertSessionHasNoErrors();
        $this->assertEquals(40, $this->balance($facilityId, 'رخام', $wh->id));
        $this->assertEquals(5, $this->balance($facilityId, 'رخام'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\BusinessActivity;
use App\Models\DeliveryNote;
use App\Models\InstallationOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DeliveryNoteService;
use App\Services\InstallationOrderService;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeliveriesInstallationsTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(bool $manufacturing = true): User
    {
        $user = $this->makeFacilityUser();
        if ($manufacturing) {
            $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        }
        FacilityAccess::ensureCatalog();
        $facility = $user->facilities()->first();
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

    /** A completed work order with $qty produced on a single line. */
    private function completedWorkOrder(User $user, float $qty = 5): WorkOrder
    {
        $facilityId = $user->facilities()->first()->id;
        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'title' => 'أبواب', 'client_name' => 'عميل أ', 'priority' => 'normal',
            'items' => [['description' => 'باب', 'unit' => 'حبة', 'quantity' => $qty]],
        ])->assertSessionHasNoErrors();
        $o = WorkOrder::where('facility_id', $facilityId)->latest('id')->firstOrFail();
        $item = $o->items()->first();
        $act = fn (string $action) => $this->actingAs($user)->post(route('facility.workorders.transition', $o), ['action' => $action]);
        $act('release');
        $act('start');
        $this->actingAs($user)->post(route('facility.workorders.production', $o), ['item_id' => $item->id, 'quantity' => $qty]);
        $act('to_quality');
        $act('quality_pass');
        $this->assertSame('completed', $o->fresh()->status);

        return $o->fresh('items');
    }

    private function deliveryData(array $over = [], ?WorkOrder $wo = null): array
    {
        $items = $over['items'] ?? [['description' => 'باب', 'unit' => 'حبة', 'quantity' => 2]];
        unset($over['items']);
        if ($wo) {
            $items[0]['work_order_item_id'] = $wo->items->first()->id;
        }

        return array_merge([
            'work_order_id' => $wo?->id,
            'client_name' => 'عميل',
            'address' => 'الرياض',
            'driver_name' => 'سائق',
            'vehicle_no' => '1234',
        ], $over) + ['items' => $items];
    }

    public function test_the_pages_exist_only_for_companies_with_the_manufacturing_activity(): void
    {
        $without = $this->factoryOwner(false);
        $with = $this->factoryOwner(true);

        $this->actingAs($without)->get(route('facility.deliveries.index'))->assertNotFound();
        $this->actingAs($without)->get(route('facility.installations.index'))->assertNotFound();
        $this->actingAs($with)->get(route('facility.deliveries.index'))->assertOk();
        $this->actingAs($with)->get(route('facility.installations.index'))->assertOk();
    }

    public function test_a_delivery_note_runs_dispatch_then_client_confirmation(): void
    {
        $user = $this->factoryOwner();
        $wo = $this->completedWorkOrder($user);

        $this->actingAs($user)->post(route('facility.deliveries.store'), $this->deliveryData([], $wo))->assertSessionHasNoErrors();
        $note = DeliveryNote::firstOrFail();
        $this->assertMatchesRegularExpression('/^DN-\d{4}-0001$/', $note->number);
        $this->assertSame('draft', $note->status);
        $this->assertSame($wo->id, $note->work_order_id);

        $this->actingAs($user)->post(route('facility.deliveries.transition', $note), ['action' => 'deliver', 'received_by' => 'أحمد'])
            ->assertSessionHasErrors('action');                                   // must dispatch first
        $this->actingAs($user)->post(route('facility.deliveries.transition', $note), ['action' => 'dispatch'])->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $note->fresh()->status);
        $this->assertEquals(2, $wo->items()->first()->delivered_qty);              // the goods left the factory

        $this->actingAs($user)->post(route('facility.deliveries.transition', $note), ['action' => 'deliver'])
            ->assertSessionHasErrors('received_by');                              // who received it?
        $this->actingAs($user)->post(route('facility.deliveries.transition', $note), ['action' => 'deliver', 'received_by' => 'أحمد']);
        $note = $note->fresh();
        $this->assertSame('delivered', $note->status);
        $this->assertSame('أحمد', $note->received_by);
        $this->assertNotNull($note->delivered_at);
        $this->actingAs($user)->get(route('facility.deliveries.show', $note))->assertOk()->assertSee($note->number);
    }

    public function test_a_delivery_cannot_exceed_what_was_produced(): void
    {
        $user = $this->factoryOwner();
        $wo = $this->completedWorkOrder($user, 5);

        $this->actingAs($user)->post(route('facility.deliveries.store'), $this->deliveryData([
            'items' => [['work_order_item_id' => $wo->items->first()->id, 'description' => 'باب', 'quantity' => 9]],
        ], $wo))->assertSessionHasErrors();
        $this->assertSame(0, DeliveryNote::count());
    }

    public function test_companies_are_isolated_and_foreign_work_order_items_are_refused(): void
    {
        $a = $this->factoryOwner();
        $b = $this->factoryOwner();
        $woA = $this->completedWorkOrder($a);

        $this->actingAs($a)->post(route('facility.deliveries.store'), $this->deliveryData([], $woA));
        $noteA = DeliveryNote::firstOrFail();
        $this->actingAs($b)->get(route('facility.deliveries.show', $noteA))->assertNotFound();
        $this->actingAs($b)->post(route('facility.deliveries.transition', $noteA), ['action' => 'dispatch'])->assertNotFound();
        $this->assertSame('draft', $noteA->fresh()->status);

        // B may not attach A's work-order line to its own delivery note
        $this->actingAs($b)->post(route('facility.deliveries.store'), $this->deliveryData([
            'items' => [['work_order_item_id' => $woA->items->first()->id, 'description' => 'x', 'quantity' => 1]],
        ]))->assertSessionHasErrors();
        $this->assertSame(1, DeliveryNote::count());
        $this->assertEquals(0, $woA->items()->first()->delivered_qty);
    }

    public function test_view_only_members_can_read_but_not_manage(): void
    {
        $owner = $this->factoryOwner();
        $viewer = $this->member($owner, ['deliveries.view']);
        $manager = $this->member($owner, ['deliveries.view', 'deliveries.manage']);
        $instViewer = $this->member($owner, ['install.view']);

        $this->actingAs($viewer)->get(route('facility.deliveries.index'))->assertOk();
        $this->actingAs($viewer)->get(route('facility.deliveries.create'))->assertRedirect();   // form is for managers
        $this->actingAs($viewer)->post(route('facility.deliveries.store'), $this->deliveryData())->assertRedirect();
        $this->assertSame(0, DeliveryNote::count());

        $this->actingAs($manager)->post(route('facility.deliveries.store'), $this->deliveryData())->assertSessionHasNoErrors();
        $note = DeliveryNote::firstOrFail();
        $this->actingAs($viewer)->post(route('facility.deliveries.transition', $note), ['action' => 'dispatch'])->assertRedirect();
        $this->assertSame('draft', $note->fresh()->status);
        $this->actingAs($manager)->post(route('facility.deliveries.transition', $note), ['action' => 'dispatch']);
        $this->assertSame('dispatched', $note->fresh()->status);

        $this->actingAs($instViewer)->get(route('facility.installations.index'))->assertOk();
        $this->actingAs($instViewer)->get(route('facility.installations.create'))->assertRedirect();
        $this->actingAs($instViewer)->post(route('facility.installations.store'), ['title' => 'x'])->assertRedirect();
        $this->assertSame(0, InstallationOrder::count());
    }

    public function test_an_installation_runs_schedule_start_finish_accept_and_closes_the_work_order(): void
    {
        $user = $this->factoryOwner();
        $wo = $this->completedWorkOrder($user);

        $this->actingAs($user)->post(route('facility.installations.store'), [
            'title' => 'تركيب أبواب', 'work_order_id' => $wo->id, 'client_name' => 'عميل',
            'site_address' => 'موقع 1', 'scheduled_date' => now()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors();
        $order = InstallationOrder::firstOrFail();
        $this->assertMatchesRegularExpression('/^INS-\d{4}-0001$/', $order->number);
        $this->assertSame('draft', $order->status);

        $act = fn (string $action, array $extra = []) => $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => $action] + $extra);
        $act('finish')->assertSessionHasErrors('action');                          // draft can't finish
        $act('schedule');
        $this->assertSame('scheduled', $order->fresh()->status);
        $act('start');
        $this->assertSame('in_progress', $order->fresh()->status);
        $act('accept')->assertSessionHasErrors('action');                          // must finish first
        $act('finish');
        $this->assertSame('installed', $order->fresh()->status);
        $act('accept');
        $this->assertSame('accepted', $order->fresh()->status);
        $this->assertSame('delivered', $wo->fresh()->status);                      // the chain is closed
    }

    public function test_scheduling_needs_a_date_and_cancelling_needs_a_reason(): void
    {
        $user = $this->factoryOwner();
        $this->actingAs($user)->post(route('facility.installations.store'), ['title' => 'تركيب'])->assertSessionHasNoErrors();
        $order = InstallationOrder::firstOrFail();

        $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => 'schedule'])
            ->assertSessionHasErrors('scheduled_date');
        $this->assertSame('draft', $order->fresh()->status);

        $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => 'cancel'])
            ->assertSessionHasErrors('note');
        $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => 'cancel', 'note' => 'العميل أجل']);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_installations_are_isolated_between_companies(): void
    {
        $a = $this->factoryOwner();
        $b = $this->factoryOwner();
        $this->actingAs($a)->post(route('facility.installations.store'), ['title' => 'تركيب']);
        $order = InstallationOrder::firstOrFail();

        $this->actingAs($b)->get(route('facility.installations.show', $order))->assertNotFound();
        $this->actingAs($b)->get(route('facility.installations.edit', $order))->assertNotFound();
        $this->actingAs($b)->post(route('facility.installations.transition', $order), ['action' => 'cancel', 'note' => 'x'])->assertNotFound();
        $this->actingAs($b)->delete(route('facility.installations.destroy', $order))->assertNotFound();
        $this->assertSame('draft', $order->fresh()->status);
    }

    public function test_draft_is_editable_and_only_drafts_can_be_deleted(): void
    {
        $user = $this->factoryOwner();
        $this->actingAs($user)->post(route('facility.installations.store'), ['title' => 'تركيب', 'scheduled_date' => now()->toDateString()]);
        $order = InstallationOrder::firstOrFail();

        $this->actingAs($user)->put(route('facility.installations.update', $order), ['title' => 'معدل', 'scheduled_date' => now()->addDay()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('معدل', $order->fresh()->title);

        // scheduled stays editable (rescheduling / swapping the technician), but starting locks it
        $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => 'schedule']);
        $this->actingAs($user)->put(route('facility.installations.update', $order), ['title' => 'بعد الجدولة'])->assertSessionHasNoErrors();
        $this->assertSame('بعد الجدولة', $order->fresh()->title);
        $this->actingAs($user)->post(route('facility.installations.transition', $order), ['action' => 'start']);
        $this->actingAs($user)->put(route('facility.installations.update', $order), ['title' => 'بعد البدء'])
            ->assertRedirect(route('facility.installations.show', $order));
        $this->assertSame('بعد الجدولة', $order->fresh()->title);
        $this->actingAs($user)->delete(route('facility.installations.destroy', $order))->assertSessionHasErrors();
        $this->assertDatabaseHas('installation_orders', ['id' => $order->id]);
    }

    public function test_every_label_shown_in_the_screens_is_translated_in_all_languages(): void
    {
        $labels = array_merge(
            array_values(DeliveryNote::STATUSES), array_map(fn ($a) => $a[3], DeliveryNoteService::ACTIONS),
            array_values(InstallationOrder::STATUSES), array_map(fn ($a) => $a[3], InstallationOrderService::ACTIONS),
        );
        foreach (['en', 'ur', 'zh'] as $locale) {
            $dict = json_decode(file_get_contents(base_path("resources/lang/$locale.json")), true);
            foreach ($labels as $label) {
                $this->assertArrayHasKey($label, $dict, "$locale is missing: $label");
                $this->assertNotSame('', trim($dict[$label]));
            }
        }
    }
}

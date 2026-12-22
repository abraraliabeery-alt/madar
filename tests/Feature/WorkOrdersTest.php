<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\BusinessActivity;
use App\Models\Role;
use App\Models\SampleOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use App\Support\CustomFields;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(bool $manufacturing = true): User
    {
        $user = $this->makeFacilityUser();
        if ($manufacturing) {
            $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        }
        FacilityAccess::ensureCatalog();
        \App\Models\Quote::create(['facility_id' => $user->facilities()->first()->id, 'created_by' => $user->id, 'quote_number' => 'Q-T-' . uniqid(), 'title' => 't', 'client_name' => 'عميل أ', 'status' => 'sent']);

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

    private function create(User $user, array $over = []): WorkOrder
    {
        $payload = $over + ['title' => 'أبواب المشروع', 'client_name' => 'عميل أ', 'priority' => 'normal',
            'items' => [['description' => 'باب ٩٠×٢١٠', 'unit' => 'حبة', 'quantity' => 10], ['description' => 'إطار', 'unit' => 'حبة', 'quantity' => 4]]];
        $this->actingAs($user)->post(route('facility.workorders.store'), $payload)->assertSessionHasNoErrors();

        return WorkOrder::where('facility_id', $user->facilities()->first()->id)->latest('id')->firstOrFail();
    }

    private function act(User $user, WorkOrder $o, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->post(route('facility.workorders.transition', $o), ['action' => $action, 'note' => $note]);
    }

    private function produce(User $user, WorkOrder $o, int $itemId, $qty)
    {
        return $this->actingAs($user)->post(route('facility.workorders.production', $o), ['item_id' => $itemId, 'quantity' => $qty]);
    }

    public function test_the_pages_exist_only_for_companies_with_the_manufacturing_activity(): void
    {
        $without = $this->factoryOwner(false);
        $with = $this->factoryOwner(true);

        $this->actingAs($without)->get(route('facility.workorders.index'))->assertNotFound();
        $this->actingAs($without)->post(route('facility.workorders.store'), ['title' => 'x'])->assertNotFound();
        $this->assertSame(0, WorkOrder::count());
        $this->actingAs($with)->get(route('facility.workorders.index'))->assertOk();
        $this->actingAs($with)->get(route('facility.dashboard'))->assertSee(route('facility.workorders.index'), false);
    }

    public function test_an_order_runs_from_release_through_production_and_quality_to_delivery(): void
    {
        $user = $this->factoryOwner();
        $o = $this->create($user);
        $this->assertMatchesRegularExpression('/^WO-\d{4}-0001$/', $o->number);
        $this->assertSame(2, $o->items()->count());
        $this->assertSame(0, $o->progress());
        $door = $o->items()->orderBy('id')->first();
        $frame = $o->items()->get()->last();

        $this->act($user, $o, 'start')->assertSessionHasErrors('action');          // not released yet
        $this->act($user, $o, 'release')->assertSessionHasNoErrors();
        $this->act($user, $o, 'start');
        $this->assertSame('in_production', $o->fresh()->status);
        $this->assertNotNull($o->fresh()->started_at);

        $this->act($user, $o, 'to_quality')->assertSessionHasErrors('action');     // nothing produced yet
        $this->produce($user, $o, $door->id, 6)->assertSessionHasNoErrors();
        $this->produce($user, $o, $door->id, 4);
        $this->assertSame(71, $o->fresh()->load('items')->progress());             // 10 of 14 = 71%
        $this->act($user, $o, 'to_quality')->assertSessionHasErrors('action');     // frames still missing
        $this->produce($user, $o, $frame->id, 4);
        $this->assertSame(100, $o->fresh()->load('items')->progress());

        $this->act($user, $o, 'to_quality');
        $this->act($user, $o, 'quality_fail')->assertSessionHasErrors('note');
        $this->act($user, $o, 'quality_fail', 'خدوش في الدهان');
        $this->assertSame('in_production', $o->fresh()->status);
        $this->act($user, $o, 'to_quality');
        $this->act($user, $o, 'quality_pass');
        $this->assertSame('completed', $o->fresh()->status);
        $this->assertNotNull($o->fresh()->completed_at);
        $this->act($user, $o, 'deliver');
        $this->assertSame('delivered', $o->fresh()->status);
        $this->actingAs($user)->get(route('facility.workorders.show', $o))->assertOk()->assertSee($o->number);
        $this->assertSame(3, $o->productions()->count());
    }

    public function test_production_cannot_exceed_the_ordered_quantity_or_happen_outside_production(): void
    {
        $user = $this->factoryOwner();
        $o = $this->create($user);
        $item = $o->items()->first();

        $this->produce($user, $o, $item->id, 1)->assertSessionHasErrors('quantity');      // draft: not allowed
        $this->act($user, $o, 'release');
        $this->act($user, $o, 'start');
        $this->produce($user, $o, $item->id, 11)->assertSessionHasErrors('quantity');     // more than ordered
        $this->produce($user, $o, $item->id, 0)->assertSessionHasErrors('quantity');
        $this->produce($user, $o, $item->id, -3)->assertSessionHasErrors('quantity');
        $this->produce($user, $o, 999999, 1)->assertSessionHasErrors('item_id');
        $this->produce($user, $o, $item->id, 7)->assertSessionHasNoErrors();
        $this->produce($user, $o, $item->id, 4)->assertSessionHasErrors('quantity');      // only 3 left
        $this->assertEquals(7, $item->fresh()->produced_qty);
        $this->assertSame(1, $o->productions()->count());
    }

    public function test_draft_is_editable_release_needs_items_and_cancel_needs_a_reason(): void
    {
        $user = $this->factoryOwner();
        $o = $this->create($user);
        $this->actingAs($user)->put(route('facility.workorders.update', $o), ['title' => 'معدل', 'priority' => 'urgent', 'items' => [['description' => 'بند وحيد', 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame('معدل', $o->fresh()->title);
        $this->assertSame(1, $o->items()->count());                                       // lines are replaced
        $this->actingAs($user)->put(route('facility.workorders.update', $o), ['title' => 'x', 'priority' => 'normal', 'items' => []])->assertSessionHasErrors('items');
        $this->actingAs($user)->put(route('facility.workorders.update', $o), ['title' => 'x', 'priority' => 'normal', 'items' => [['description' => 'a', 'quantity' => 0]]])->assertSessionHasErrors('items.0.quantity');

        $this->act($user, $o, 'cancel')->assertSessionHasErrors('note');
        $this->act($user, $o, 'release');
        $this->actingAs($user)->put(route('facility.workorders.update', $o), ['title' => 'بعد الإصدار', 'priority' => 'normal', 'items' => [['description' => 'a', 'quantity' => 1]]])->assertRedirect(route('facility.workorders.show', $o));
        $this->assertSame('معدل', $o->fresh()->title);                                   // frozen after release
        $this->act($user, $o, 'cancel', 'العميل ألغى');
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->act($user, $o, 'release')->assertSessionHasErrors('action');
    }

    public function test_each_step_needs_its_own_permission(): void
    {
        $owner = $this->factoryOwner();
        $o = $this->create($owner);
        $planner = $this->member($owner, ['workorders.view', 'workorders.edit']);
        $shop = $this->member($owner, ['workorders.view', 'workorders.factory']);
        $qa = $this->member($owner, ['workorders.view', 'workorders.quality']);
        $viewer = $this->member($owner, ['workorders.view']);

        $this->act($viewer, $o, 'release')->assertRedirect();
        $this->assertSame('draft', $o->fresh()->status);
        $this->act($planner, $o, 'release')->assertSessionHasNoErrors();
        $this->act($planner, $o, 'start')->assertSessionHasErrors('action');          // planning can't run the shop
        $this->act($shop, $o, 'start')->assertSessionHasNoErrors();
        $item = $o->items()->first();
        $this->produce($planner, $o, $item->id, 1)->assertRedirect();                 // not allowed through the gate
        $this->assertSame(0, $o->productions()->count());
        $this->produce($shop, $o, $item->id, 10)->assertSessionHasNoErrors();
        $this->produce($shop, $o, $o->items()->get()->last()->id, 4);
        $this->act($shop, $o, 'to_quality');
        $this->act($shop, $o, 'quality_pass')->assertSessionHasErrors('action');      // the shop can't pass its own work
        $this->act($qa, $o, 'quality_pass')->assertSessionHasNoErrors();
        $this->assertSame('completed', $o->fresh()->status);

        $this->assertSame(['deliver'], app(WorkOrderService::class)->available($o->fresh(), $planner));
        $this->assertSame([], app(WorkOrderService::class)->available($o->fresh(), $viewer));
        $this->actingAs($viewer)->get(route('facility.workorders.create'))->assertRedirect();   // view only: no creating
    }

    public function test_companies_are_isolated_and_foreign_links_are_refused(): void
    {
        $a = $this->factoryOwner();
        $b = $this->factoryOwner();
        $oa = $this->create($a);
        $ob = $this->create($b);
        $this->assertSame($oa->number, $ob->number);                                   // each company counts from 0001

        $this->actingAs($b)->get(route('facility.workorders.show', $oa))->assertNotFound();
        $this->actingAs($b)->get(route('facility.workorders.edit', $oa))->assertNotFound();
        $this->act($b, $oa, 'release')->assertNotFound();
        $this->produce($b, $oa, $oa->items()->first()->id, 1)->assertNotFound();
        $this->actingAs($b)->delete(route('facility.workorders.destroy', $oa))->assertNotFound();
        $this->assertSame('draft', $oa->fresh()->status);

        $sampleOfA = SampleOrder::create(['facility_id' => $a->facilities()->first()->id, 'number' => 'SMP-X-1', 'title' => 's', 'status' => 'approved']);
        $this->actingAs($b)->post(route('facility.workorders.store'), ['title' => 't', 'priority' => 'normal', 'sample_order_id' => $sampleOfA->id, 'items' => [['description' => 'a', 'quantity' => 1]]])
            ->assertSessionHasErrors('sample_order_id');
        $this->actingAs($b)->post(route('facility.workorders.store'), ['title' => 't', 'priority' => 'normal', 'assigned_to' => $a->id, 'items' => [['description' => 'a', 'quantity' => 1]]])
            ->assertSessionHasErrors('assigned_to');
    }

    public function test_an_approved_sample_becomes_a_work_order_in_one_step(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $sample = SampleOrder::create(['facility_id' => $facilityId, 'number' => 'SMP-T-1', 'title' => 'عينة باب البلوط', 'client_name' => 'شركة س', 'status' => 'approved']);

        $this->actingAs($user)->get(route('facility.samples.show', $sample))->assertSee(route('facility.workorders.create', ['sample' => $sample->id]), false);
        $this->actingAs($user)->get(route('facility.workorders.create', ['sample' => $sample->id]))->assertOk()->assertSee('عينة باب البلوط')->assertSee('شركة س');

        $draft = SampleOrder::create(['facility_id' => $facilityId, 'number' => 'SMP-T-2', 'title' => 'مسودة', 'status' => 'draft']);
        $this->actingAs($user)->get(route('facility.samples.show', $draft))->assertDontSee(route('facility.workorders.create', ['sample' => $draft->id]), false);

        $o = $this->create($user, ['sample_order_id' => $sample->id]);
        $this->assertSame($sample->id, $o->sample_order_id);
        $this->actingAs($user)->get(route('facility.workorders.show', $o))->assertSee('SMP-T-1');
    }

    public function test_the_company_defines_its_own_production_specifications_as_custom_fields(): void
    {
        $user = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $f = Attribute::create(['facility_id' => $facilityId, 'entity_type' => 'work_order', 'type' => 'select', 'required' => true, 'is_active' => true, 'show_in_card' => true]);
        $f->translations()->create(['locale' => app()->getLocale(), 'name' => 'نوع الخامة']);
        $oak = $f->options()->create(['label' => 'بلوط']);
        $mdf = $f->options()->create(['label' => 'إم دي إف']);

        $this->actingAs($user)->post(route('facility.workorders.store'), ['title' => 't', 'priority' => 'normal', 'items' => [['description' => 'a', 'quantity' => 1]]])->assertSessionHasErrors('cf.' . $f->id);
        $this->assertSame(0, WorkOrder::count());
        $o1 = $this->create($user, ['title' => 'طلب بلوط', 'cf' => [$f->id => (string) $oak->id]]);
        $o2 = $this->create($user, ['title' => 'طلب إم دي إف', 'cf' => [$f->id => (string) $mdf->id]]);

        $ids = fn (array $cff) => $this->actingAs($user)->get(route('facility.workorders.index', ['cff' => $cff]))->assertOk()->viewData('orders')->pluck('id')->all();
        $this->assertSame([$o1->id], $ids([$f->id => (string) $oak->id]));
        $this->actingAs($user)->get(route('facility.workorders.index'))->assertSee('نوع الخامة')->assertSee('إم دي إف');
        $this->actingAs($user)->get(route('facility.workorders.show', $o2))->assertSee('إم دي إف');
        $this->assertEquals($o1->id, CustomFields::values($o1)->first()->entity_id);
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $user = $this->factoryOwner();
        $o = $this->create($user);
        $this->act($user, $o, 'release');
        $this->actingAs($user)->delete(route('facility.workorders.destroy', $o))->assertSessionHasErrors();
        $this->assertDatabaseHas('work_orders', ['id' => $o->id]);

        $d = $this->create($user, ['title' => 'مسودة']);
        $this->actingAs($user)->delete(route('facility.workorders.destroy', $d))->assertRedirect(route('facility.workorders.index'));
        $this->assertDatabaseMissing('work_orders', ['id' => $d->id]);
        $this->assertDatabaseMissing('work_order_items', ['work_order_id' => $d->id]);
    }

    public function test_every_label_shown_in_the_work_order_screens_is_translated_in_all_languages(): void
    {
        $labels = array_merge(array_values(WorkOrder::STATUSES), array_values(WorkOrder::PRIORITIES), array_map(fn ($a) => $a[3], array_values(WorkOrderService::ACTIONS)));
        foreach (['en', 'ur', 'zh'] as $locale) {
            $dict = json_decode(file_get_contents(base_path("resources/lang/$locale.json")), true);
            foreach ($labels as $label) {
                $this->assertArrayHasKey($label, $dict, "$locale is missing: $label");
                $this->assertNotSame('', trim($dict[$label]));
            }
        }
    }
}

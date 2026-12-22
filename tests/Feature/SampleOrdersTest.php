<?php

namespace Tests\Feature;

use App\Models\AttributeValue;
use App\Models\BusinessActivity;
use App\Models\Facility;
use App\Models\Role;
use App\Models\SampleOrder;
use App\Models\User;
use App\Services\SampleOrderService;
use App\Support\CustomFields;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SampleOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(bool $manufacturing = true): User
    {
        $user = $this->makeFacilityUser();
        if ($manufacturing) {
            $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        }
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

    private function create(User $user, array $over = []): SampleOrder
    {
        $this->actingAs($user)->post(route('facility.samples.store'), $over + ['title' => 'عينة باب', 'client_name' => 'عميل أ', 'cost' => 500])->assertSessionHasNoErrors();

        return SampleOrder::where('facility_id', $user->facilities()->first()->id)->latest('id')->firstOrFail();
    }

    private function act(User $user, SampleOrder $s, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->post(route('facility.samples.transition', $s), ['action' => $action, 'note' => $note]);
    }

    public function test_the_pages_exist_only_for_companies_with_the_manufacturing_activity(): void
    {
        $without = $this->factoryOwner(false);
        $with = $this->factoryOwner(true);

        $this->actingAs($without)->get(route('facility.samples.index'))->assertNotFound();
        $this->actingAs($without)->post(route('facility.samples.store'), ['title' => 'x', 'client_name' => 'y'])->assertNotFound();
        $this->assertSame(0, SampleOrder::count());
        $this->actingAs($without)->get(route('facility.dashboard'))->assertDontSee(route('facility.samples.index'), false);

        $this->actingAs($with)->get(route('facility.samples.index'))->assertOk();
        $this->actingAs($with)->get(route('facility.dashboard'))->assertSee(route('facility.samples.index'), false);

        // switching the activity off hides it again
        $with->facilities()->first()->activities()->detach();
        $this->actingAs($with)->get(route('facility.samples.index'))->assertNotFound();
    }

    public function test_a_paid_sample_goes_through_finance_factory_and_client_approval(): void
    {
        $user = $this->factoryOwner();
        $s = $this->create($user);
        $this->assertSame('draft', $s->status);
        $this->assertMatchesRegularExpression('/^SMP-\d{4}-0001$/', $s->number);

        foreach ([['submit', 'pending_finance'], ['finance_approve', 'sent_to_factory'], ['start', 'in_progress'], ['ready', 'ready'],
                  ['handover', 'handed_to_sales'], ['present', 'presented'], ['customer_approve', 'approved'], ['close', 'closed']] as [$action, $expected]) {
            $this->act($user, $s, $action)->assertSessionHasNoErrors();
            $this->assertSame($expected, $s->fresh()->status, $action);
        }
        $this->assertNotNull($s->fresh()->closed_at);
        $this->assertSame(9, $s->events()->count());   // created + 8 steps
        $this->actingAs($user)->get(route('facility.samples.show', $s))->assertOk()->assertSee($s->number);
    }

    public function test_a_free_sample_skips_finance_and_a_changed_sample_is_reworked(): void
    {
        $user = $this->factoryOwner();
        $free = $this->create($user, ['is_free' => 1, 'cost' => 999]);
        $this->assertEquals(0, $free->cost);
        $this->act($user, $free, 'submit');
        $this->assertSame('sent_to_factory', $free->fresh()->status);

        foreach (['start', 'ready', 'handover', 'present'] as $a) {
            $this->act($user, $free, $a);
        }
        $this->act($user, $free, 'customer_changes')->assertSessionHasErrors('note');            // reason required
        $this->assertSame('presented', $free->fresh()->status);
        $this->act($user, $free, 'customer_changes', 'اللون أغمق')->assertSessionHasNoErrors();
        $this->assertSame('needs_change', $free->fresh()->status);

        $this->actingAs($user)->put(route('facility.samples.update', $free), ['title' => 'عينة معدلة', 'client_name' => 'عميل أ'])->assertSessionHasNoErrors();
        $this->assertSame('عينة معدلة', $free->fresh()->title);
        $this->act($user, $free, 'rework');
        $this->act($user, $free, 'start');
        $this->assertSame('in_progress', $free->fresh()->status);
        // no longer editable once in production
        $this->actingAs($user)->put(route('facility.samples.update', $free), ['title' => 'مرفوض', 'client_name' => 'x'])->assertRedirect(route('facility.samples.show', $free));
        $this->assertSame('عينة معدلة', $free->fresh()->title);
    }

    public function test_invalid_steps_are_refused_and_the_sample_does_not_move(): void
    {
        $user = $this->factoryOwner();
        $s = $this->create($user);

        foreach (['start', 'ready', 'handover', 'customer_approve', 'close', 'finance_approve'] as $action) {
            $this->act($user, $s, $action)->assertSessionHasErrors('action');
        }
        $this->actingAs($user)->post(route('facility.samples.transition', $s), ['action' => 'teleport'])->assertSessionHasErrors('action');
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertSame(1, $s->events()->count());

        $this->act($user, $s, 'submit');
        $this->act($user, $s, 'submit')->assertSessionHasErrors('action');   // not twice
        $this->act($user, $s, 'finance_reject')->assertSessionHasErrors('note');
        $this->act($user, $s, 'finance_reject', 'السعر غير مقبول');
        $this->assertSame('rejected', $s->fresh()->status);
    }

    public function test_each_step_needs_its_own_permission(): void
    {
        $owner = $this->factoryOwner();
        $s = $this->create($owner);
        $sales = $this->member($owner, ['samples.view', 'samples.edit']);
        $finance = $this->member($owner, ['samples.view', 'samples.finance']);
        $factory = $this->member($owner, ['samples.view', 'samples.factory']);
        $viewer = $this->member($owner, ['samples.view']);

        $this->act($viewer, $s, 'submit')->assertRedirect();   // the gate sends a view-only member back
        $this->assertSame('draft', $s->fresh()->status);
        $this->act($sales, $s, 'submit')->assertSessionHasNoErrors();
        $this->act($sales, $s, 'finance_approve')->assertSessionHasErrors('action');     // sales can't approve cost
        $this->act($factory, $s, 'finance_approve')->assertSessionHasErrors('action');
        $this->act($finance, $s, 'finance_approve')->assertSessionHasNoErrors();
        $this->act($sales, $s, 'start')->assertSessionHasErrors('action');               // sales can't run the factory
        $this->act($factory, $s, 'start')->assertSessionHasNoErrors();
        $this->act($factory, $s, 'ready');
        $this->act($factory, $s, 'handover');
        $this->act($factory, $s, 'present')->assertSessionHasErrors('action');           // factory doesn't talk to the client
        $this->assertSame('handed_to_sales', $s->fresh()->status);

        $this->assertSame(['present'], app(SampleOrderService::class)->available($s->fresh(), $sales));
        $this->assertSame([], app(SampleOrderService::class)->available($s->fresh(), $viewer));
        $this->actingAs($viewer)->get(route('facility.samples.create'))->assertStatus(302);   // view only: no creating
    }

    public function test_companies_are_isolated_and_numbering_is_per_company(): void
    {
        $a = $this->factoryOwner();
        $b = $this->factoryOwner();
        $sa = $this->create($a);
        $sb = $this->create($b);
        $this->assertSame($sa->number, $sb->number);   // each company counts from 0001

        $this->actingAs($b)->get(route('facility.samples.show', $sa))->assertNotFound();
        $this->actingAs($b)->get(route('facility.samples.edit', $sa))->assertNotFound();
        $this->act($b, $sa, 'submit')->assertNotFound();
        $this->actingAs($b)->delete(route('facility.samples.destroy', $sa))->assertNotFound();
        $this->assertSame('draft', $sa->fresh()->status);
        $this->assertStringNotContainsString($sa->title . '-A', $this->actingAs($b)->get(route('facility.samples.index'))->getContent());

        // a lead / project / assignee of another company is refused
        $lead = \App\Models\Lead::create(['facility_id' => $a->facilities()->first()->id, 'name' => 'عميل شركة أ', 'stage' => 'new']);
        $this->actingAs($b)->post(route('facility.samples.store'), ['title' => 't', 'lead_id' => $lead->id])->assertSessionHasErrors('lead_id');
        $this->actingAs($b)->post(route('facility.samples.store'), ['title' => 't', 'client_name' => 'c', 'assigned_to' => $a->id])->assertSessionHasErrors('assigned_to');
        $this->actingAs($b)->post(route('facility.samples.store'), ['title' => 't'])->assertSessionHasErrors('client_id');   // a client is required
    }

    public function test_each_company_defines_its_own_sample_specifications_as_custom_fields(): void
    {
        $user = $this->factoryOwner();
        $other = $this->factoryOwner();
        $facilityId = $user->facilities()->first()->id;
        $mk = fn ($facId, $name, $type, $x = []) => tap(\App\Models\Attribute::create(array_merge(['facility_id' => $facId, 'entity_type' => 'sample_order', 'type' => $type, 'required' => false, 'is_active' => true], $x)),
            fn ($a) => $a->translations()->create(['locale' => app()->getLocale(), 'name' => $name]));
        $thick = $mk($facilityId, 'السماكة (مم)', 'number', ['required' => true, 'show_in_card' => true]);
        $color = $mk($facilityId, 'اللون', 'text');
        $mk($other->facilities()->first()->id, 'حقل غيري', 'text');

        $this->actingAs($user)->post(route('facility.samples.store'), ['title' => 't', 'client_name' => 'c'])->assertSessionHasErrors('cf.' . $thick->id);
        $this->assertSame(0, SampleOrder::count());

        $s1 = $this->create($user, ['title' => 'عينة ١', 'cf' => [$thick->id => '1.5', $color->id => 'رمادي']]);
        $s2 = $this->create($user, ['title' => 'عينة ٢', 'cf' => [$thick->id => '3']]);
        $this->assertEquals(1.5, CustomFields::values($s1)[$thick->id]->value_number);

        $ids = fn (array $cff) => $this->actingAs($user)->get(route('facility.samples.index', ['cff' => $cff]))->assertOk()->viewData('samples')->pluck('id')->all();
        $this->assertSame([$s2->id], $ids([$thick->id => ['min' => 2]]));
        $this->assertSame([$s1->id], $ids([$color->id => 'رمادي']));
        $this->actingAs($user)->get(route('facility.samples.index'))->assertSee('السماكة (مم)')->assertSee('1.5');
        $this->actingAs($user)->get(route('facility.samples.show', $s1))->assertSee('رمادي');
        $this->actingAs($other)->get(route('facility.samples.create'))->assertDontSee('السماكة');

        $s1->delete();   // values go with the sample
        $this->assertSame(0, AttributeValue::where('entity_id', $s1->id)->where('entity_type', 'sample_order')->count());
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $user = $this->factoryOwner();
        $s = $this->create($user);
        $this->act($user, $s, 'submit');
        $this->actingAs($user)->delete(route('facility.samples.destroy', $s))->assertSessionHasErrors();
        $this->assertDatabaseHas('sample_orders', ['id' => $s->id]);

        $d = $this->create($user, ['title' => 'مسودة']);
        $this->actingAs($user)->delete(route('facility.samples.destroy', $d))->assertRedirect(route('facility.samples.index'));
        $this->assertDatabaseMissing('sample_orders', ['id' => $d->id]);
    }

    public function test_every_label_shown_in_the_samples_screens_is_translated_in_all_languages(): void
    {
        $labels = array_merge(array_values(SampleOrder::STATUSES), array_map(fn ($a) => $a[3], array_values(SampleOrderService::ACTIONS)));
        foreach (['en', 'ur', 'zh'] as $locale) {
            $dict = json_decode(file_get_contents(base_path("resources/lang/$locale.json")), true);
            foreach ($labels as $label) {
                $this->assertArrayHasKey($label, $dict, "$locale is missing: $label");
                $this->assertNotSame('', trim($dict[$label]));
            }
        }
        // and the page really renders them in the user's language
        $user = $this->factoryOwner();
        $s = $this->create($user);
        app()->setLocale('en');
        $this->actingAs($user)->withSession(['locale' => 'en'])->get(route('facility.samples.show', $s) . '?lang=en')->assertOk()->assertSee('Draft');
    }
}

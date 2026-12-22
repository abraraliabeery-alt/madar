<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A user who belongs to several companies of a group picks the one they work in. */
class GroupCompanySwitchTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $name, User $owner): Facility
    {
        $facility = Facility::create(['name' => $name, 'slug' => 'co-' . uniqid(), 'is_active' => true]);
        $facility->update(['owner_user_id' => $owner->id]);
        $owner->facilities()->attach($facility->id);

        return $facility;
    }

    public function test_user_switches_between_their_companies_and_everything_follows(): void
    {
        $owner = $this->makeUser('facility');
        $first = $this->company('Holding Development', $owner);
        $second = $this->company('Holding Hotels', $owner);

        $this->actingAs($owner);
        $this->assertSame($first->id, $owner->facilities()->first()->id);

        $this->post(route('facility.switch-company', $second))->assertRedirect(route('facility.dashboard'));
        $this->assertSame($second->id, session(User::CURRENT_FACILITY_SESSION_KEY));
        $this->assertSame($second->id, $owner->fresh()->facilities()->first()->id);
        $this->assertSame($second->id, $owner->fresh()->mainFacility()->id);
        // counting and listing still work with the ordering in place
        $this->assertSame(2, $owner->fresh()->facilities()->count());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $owner->fresh()->facilities()->pluck('facilities.id')->all());

        $this->post(route('facility.switch-company', $first))->assertRedirect(route('facility.dashboard'));
        $this->assertSame($first->id, $owner->fresh()->facilities()->first()->id);
    }

    public function test_user_cannot_switch_into_a_company_they_do_not_belong_to(): void
    {
        $owner = $this->makeUser('facility');
        $this->company('Mine', $owner);
        $stranger = $this->makeUser('facility');
        $foreign = $this->company('Not mine', $stranger);

        $this->actingAs($owner)->post(route('facility.switch-company', $foreign))->assertNotFound();
        $this->assertNull(session(User::CURRENT_FACILITY_SESSION_KEY));
    }

    public function test_choice_never_leaks_to_other_users(): void
    {
        $owner = $this->makeUser('facility');
        $this->company('A', $owner);
        $b = $this->company('B', $owner);
        $other = $this->makeUser('facility');
        $otherCo = $this->company('C', $other);
        $other->facilities()->attach($b->id);

        $this->actingAs($owner)->post(route('facility.switch-company', $b));
        // the other user's own first company is unaffected by the signed-in user's choice
        $this->assertSame($otherCo->id, $other->fresh()->facilities()->first()->id);
    }
}

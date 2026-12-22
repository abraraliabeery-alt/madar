<?php

namespace Tests\Feature;

use App\Models\BusinessActivity;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessActivitiesTest extends TestCase
{
    use RefreshDatabase;

    private function ids(Facility $f): array
    {
        return $f->activities()->pluck('business_activities.code')->sort()->values()->all();
    }

    public function test_catalogue_is_seeded_with_all_four_languages(): void
    {
        $this->assertSame(['contracting', 'manufacturing', 'real_estate', 'showroom'], BusinessActivity::orderBy('code')->pluck('code')->all());
        foreach (BusinessActivity::with('translations')->get() as $a) {
            $this->assertEqualsCanonicalizing(['ar', 'en', 'ur', 'zh'], $a->translations->pluck('locale')->all(), $a->code);
            $this->assertTrue($a->translations->every(fn ($t) => filled($t->name) && filled($t->description)));
        }
    }

    public function test_existing_companies_are_backfilled_from_their_category_without_changing_behaviour(): void
    {
        $make = function (string $mode) {
            $cat = FacilityCategory::create(['name' => 'c' . $mode, 'platform_mode' => $mode, 'is_active' => true]);
            $f = Facility::create(['name' => 'F ' . $mode, 'slug' => 'f-' . $mode . uniqid(), 'is_active' => true, 'facility_category_id' => $cat->id]);

            return $f;
        };
        $re = $make('real_estate');
        $ct = $make('contracting');
        $lc = $make('lifecycle');
        $none = Facility::create(['name' => 'No category', 'slug' => 'n' . uniqid(), 'is_active' => true]);

        BusinessActivity::backfillFromCategories();
        BusinessActivity::backfillFromCategories();   // idempotent

        $this->assertSame(['real_estate'], $this->ids($re));
        $this->assertSame(['contracting'], $this->ids($ct));
        $this->assertSame(['contracting', 'real_estate'], $this->ids($lc));
        $this->assertSame([], $this->ids($none));
        // the existing behaviour still comes from the category, untouched
        $this->assertTrue($ct->fresh()->isContractor());
        $this->assertFalse($re->fresh()->isContractor());
    }

    public function test_company_switches_activities_on_and_off_and_can_run_several(): void
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $ids = BusinessActivity::pluck('id', 'code');

        $this->actingAs($user)->put(route('facility.activities.update'), ['activities' => [$ids['contracting'], $ids['manufacturing']]])
            ->assertRedirect(route('facility.activities.index'));
        $this->assertSame(['contracting', 'manufacturing'], $this->ids($facility));
        $this->assertTrue($facility->hasActivity('manufacturing'));
        $this->assertFalse($facility->hasActivity('showroom'));

        $this->actingAs($user)->put(route('facility.activities.update'), ['activities' => [$ids['showroom']]]);
        $this->assertSame(['showroom'], $this->ids($facility));

        $this->actingAs($user)->put(route('facility.activities.update'), [])->assertSessionHasNoErrors();
        $this->assertSame([], $this->ids($facility));
    }

    public function test_companies_are_isolated_and_bad_input_is_refused(): void
    {
        $a = $this->makeFacilityUser();
        $b = $this->makeFacilityUser();
        $ids = BusinessActivity::pluck('id', 'code');

        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => [$ids['contracting']]]);
        $this->actingAs($b)->put(route('facility.activities.update'), ['activities' => [$ids['showroom']]]);
        $this->assertSame(['contracting'], $this->ids($a->facilities()->first()));
        $this->assertSame(['showroom'], $this->ids($b->facilities()->first()));

        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => [999999]])->assertSessionHasErrors('activities.0');
        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => 'x'])->assertSessionHasErrors('activities');
        $this->assertSame(['contracting'], $this->ids($a->facilities()->first()));

        // a retired activity can't be switched on, and one a company already has is kept
        $retired = BusinessActivity::where('code', 'manufacturing')->first();
        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => [$retired->id]]);
        $retired->update(['is_active' => false]);
        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => [$ids['contracting'], $retired->id]])->assertSessionHasErrors('activities.1');
        $this->actingAs($a)->put(route('facility.activities.update'), ['activities' => [$ids['showroom']]]);
        $this->assertSame(['manufacturing', 'showroom'], $this->ids($a->facilities()->first()));
    }

    public function test_page_shows_names_in_the_users_language(): void
    {
        $user = $this->makeFacilityUser();
        $this->actingAs($user);

        foreach (['ar' => 'التصنيع والمصانع', 'en' => 'Manufacturing &amp; factories', 'ur' => 'مینوفیکچرنگ اور فیکٹریاں', 'zh' => '制造与工厂'] as $locale => $expected) {
            app()->setLocale($locale);
            $this->withSession(['locale' => $locale])->get(route('facility.activities.index', ['lang' => $locale]))->assertOk()->assertSee($expected, false);
        }
    }

    public function test_admin_adds_a_new_sector_without_code_and_companies_can_switch_it_on(): void
    {
        $admin = $this->makeUser('admin');
        $payload = [
            'code' => 'furniture_showroom', 'icon' => 'fa-couch', 'sort' => 50,
            'translations' => ['ar' => ['name' => 'معرض أثاث', 'description' => 'عرض وبيع'], 'en' => ['name' => 'Furniture showroom'], 'ur' => ['name' => ''], 'zh' => ['name' => '']],
        ];

        $this->actingAs($admin)->post(route('admin.activities.store'), $payload)->assertSessionHasNoErrors();
        $a = BusinessActivity::where('code', 'furniture_showroom')->firstOrFail();
        $this->assertTrue($a->is_active);
        $this->assertEqualsCanonicalizing(['ar', 'en'], $a->translations->pluck('locale')->all());

        $this->actingAs($admin)->post(route('admin.activities.store'), $payload)->assertSessionHasErrors('code');                       // unique
        $this->actingAs($admin)->post(route('admin.activities.store'), ['code' => 'Bad Code'] + $payload)->assertSessionHasErrors('code'); // format
        $this->actingAs($admin)->post(route('admin.activities.store'), ['code' => 'no_name', 'translations' => ['ar' => ['name' => '']]])->assertSessionHasErrors('translations');

        $this->actingAs($admin)->put(route('admin.activities.update', $a), ['code' => 'hacked', 'icon' => 'fa-chair', 'sort' => 5, 'translations' => ['ar' => ['name' => 'معرض أثاث ومفروشات'], 'en' => ['name' => '']]])
            ->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('furniture_showroom', $a->code);           // the code never changes
        $this->assertFalse($a->is_active);                           // unchecked box = inactive
        $this->assertSame(['ar'], $a->translations()->pluck('locale')->all());

        $this->actingAs($admin)->get(route('admin.activities.index'))->assertOk()->assertSee('معرض أثاث ومفروشات');

        $a->update(['is_active' => true]);
        $company = $this->makeFacilityUser();
        $this->actingAs($company)->put(route('facility.activities.update'), ['activities' => [$a->id]]);
        $this->assertTrue($company->facilities()->first()->hasActivity('furniture_showroom'));
    }

    public function test_only_platform_admin_can_manage_the_catalogue(): void
    {
        $company = $this->makeFacilityUser();
        $payload = ['code' => 'sneaky', 'translations' => ['ar' => ['name' => 'x']]];

        $this->assertNotSame(200, $this->actingAs($company)->post(route('admin.activities.store'), $payload)->status());
        $this->assertNull(BusinessActivity::where('code', 'sneaky')->first());
        $this->assertNotSame(200, $this->actingAs($company)->get(route('admin.activities.index'))->status());
    }
}

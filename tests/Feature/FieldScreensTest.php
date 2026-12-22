<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The phone hub for site staff, the mobile stylesheet and the installable app manifest. */
class FieldScreensTest extends TestCase
{
    use RefreshDatabase;

    private function contractor(): User
    {
        $categoryId = DB::table('facility_categories')->where('platform_mode', 'contracting')->value('id')
            ?? DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->update(['facility_category_id' => $categoryId, 'owner_user_id' => $user->id]);
        FacilityAccess::ensureCatalog();

        return $user;
    }

    private function project(User $user, string $title): Product
    {
        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = new Product();
        $p->forceFill(['facility_id' => $user->facilities()->first()->id, 'owner_user_id' => $user->id, 'city_id' => $cityId, 'is_active' => true]);
        $p->save();
        DB::table('product_translations')->insert(['product_id' => $p->id, 'locale' => 'ar', 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    public function test_the_owner_sees_every_tile_of_the_chosen_project(): void
    {
        $owner = $this->contractor();
        $p = $this->project($owner, 'برج النخيل');
        $this->project($owner, 'مدرسة الأمل');

        $this->actingAs($owner)->get(route('facility.field'))->assertOk()
            ->assertSee('برج النخيل')->assertSee(__('اختر المشروع لتظهر أعمال الموقع الخاصة به'))
            ->assertSee('css/field-mobile.css', false)->assertSee('employee.webmanifest', false);
        $this->actingAs($owner)->get(route('facility.field', ['project' => $p->id]))->assertOk()
            ->assertSee(route('facility.projects.site', [$p, 'tab' => 'daily']), false)
            ->assertSee(route('facility.projects.site', [$p, 'tab' => 'hse']), false)
            ->assertSee(route('facility.submittals.create', ['product_id' => $p->id]), false)
            ->assertSee(route('facility.visits.mine'), false);
        // The choice is remembered for the next visit
        $this->actingAs($owner)->get(route('facility.field'))->assertSee(route('facility.projects.site', [$p, 'tab' => 'daily']), false);
    }

    public function test_members_see_only_their_projects_and_what_they_may_open(): void
    {
        $owner = $this->contractor();
        $mine = $this->project($owner, 'برج النخيل');
        $other = $this->project($owner, 'مدرسة الأمل');
        $facility = $owner->facilities()->first();
        $role = Role::create(['facility_id' => $facility->id, 'name' => 'مهندس', 'is_active' => true, 'project_scope' => 'assigned']);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', ['site.daily.view', 'site.daily.edit'])->pluck('id'));
        $engineer = $this->makeUser('member');
        $engineer->facilities()->attach($facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $engineer->id, 'facility_id' => $facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_user_relations')->insert(['product_id' => $mine->id, 'user_id' => $engineer->id, 'relation_type' => FacilityAccess::PROJECT_MEMBER, 'created_at' => now(), 'updated_at' => now()]);
        FacilityAccess::flush();

        // Only one project: it is picked automatically; no submittal / HSE tiles without those rights
        $this->actingAs($engineer)->get(route('facility.field'))->assertOk()
            ->assertSee('برج النخيل')->assertDontSee('مدرسة الأمل')
            ->assertSee(route('facility.projects.site', [$mine, 'tab' => 'daily']), false)
            ->assertDontSee(route('facility.submittals.create', ['product_id' => $mine->id]), false)
            ->assertDontSee(route('facility.projects.site', [$mine, 'tab' => 'hse']), false);
        // Asking for a project they are not on shows nothing of it
        $this->actingAs($engineer)->get(route('facility.field', ['project' => $other->id]))->assertOk()
            ->assertDontSee(route('facility.projects.site', [$other, 'tab' => 'daily']), false);

        // Another company never sees these projects
        $stranger = $this->contractor();
        $this->actingAs($stranger)->get(route('facility.field', ['project' => $mine->id]))->assertOk()->assertDontSee('برج النخيل');
    }

    public function test_the_app_manifest_has_field_shortcuts(): void
    {
        $m = json_decode(file_get_contents(public_path('employee.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $m['display']);
        $this->assertContains('./facility/field', array_column($m['shortcuts'], 'url'));
        $this->assertFileExists(public_path('css/field-mobile.css'));
    }
}

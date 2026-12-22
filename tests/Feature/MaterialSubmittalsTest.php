<?php

namespace Tests\Feature;

use App\Models\BoqItem;
use App\Models\MaterialSubmittal;
use App\Models\MaterialSubmittalFile;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Material submittals: submit, review results, revisions with files, permissions and company isolation. */
class MaterialSubmittalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function contractor(): User
    {
        $categoryId = DB::table('facility_categories')->where('platform_mode', 'contracting')->value('id')
            ?? DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->update(['facility_category_id' => $categoryId, 'owner_user_id' => $user->id]);
        FacilityAccess::ensureCatalog();

        return $user;
    }

    private function project(User $user): Product
    {
        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = new Product();
        $p->forceFill(['facility_id' => $user->facilities()->first()->id, 'owner_user_id' => $user->id, 'city_id' => $cityId, 'is_active' => true]);
        $p->save();
        DB::table('product_translations')->insert(['product_id' => $p->id, 'locale' => 'ar', 'title' => 'مدرسة', 'created_at' => now(), 'updated_at' => now()]);

        return $p;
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

    private function submittal(User $user, Product $project, array $extra = []): MaterialSubmittal
    {
        $this->actingAs($user)->post(route('facility.submittals.store'), array_merge([
            'product_id' => $project->id, 'title' => 'بلاط بورسلان 60×60', 'manufacturer' => 'RAK',
            'files' => [UploadedFile::fake()->create('catalog.pdf', 200, 'application/pdf')],
        ], $extra))->assertSessionHasNoErrors();

        return MaterialSubmittal::where('product_id', $project->id)->latest('id')->firstOrFail();
    }

    public function test_full_cycle_submit_review_resubmit_and_approve(): void
    {
        $user = $this->contractor();
        $project = $this->project($user);
        $item = BoqItem::create(['facility_id' => $project->facility_id, 'product_id' => $project->id, 'code' => '3.1', 'unit' => 'm2', 'quantity' => 500, 'unit_rate' => 90, 'sort' => 1]);
        $item->translations()->create(['locale' => 'ar', 'description' => 'أرضيات بورسلان']);

        $this->actingAs($user)->get(route('facility.submittals.create'))->assertOk()->assertSee('"label":"3.1', false);
        $s = $this->submittal($user, $project, ['boq_item_id' => $item->id]);
        $this->assertSame('draft', $s->status);
        $this->assertStringStartsWith('MS-', $s->number);
        $this->assertSame($item->id, $s->boq_item_id);
        $file = MaterialSubmittalFile::sole();
        Storage::disk('local')->assertExists($file->path);

        // A review is only possible once submitted
        $this->actingAs($user)->post(route('facility.submittals.review', $s), ['result' => 'approved'])->assertSessionHasErrors('result');
        $this->actingAs($user)->post(route('facility.submittals.submit', $s))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $s->fresh()->status);

        // Anything but a clean approval needs the reviewer's comments
        $this->actingAs($user)->post(route('facility.submittals.review', $s), ['result' => 'revise_resubmit'])->assertSessionHasErrors('review_note');
        $this->actingAs($user)->post(route('facility.submittals.review', $s), ['result' => 'revise_resubmit', 'review_note' => 'أرفق شهادة المطابقة'])->assertSessionHasNoErrors();
        $this->assertSame('revise_resubmit', $s->fresh()->status);

        // No new files on the old revision; a new revision instead
        $this->actingAs($user)->post(route('facility.submittals.files.store', $s), ['files' => [UploadedFile::fake()->create('x.pdf', 10)]])->assertSessionHasErrors('files');
        $this->actingAs($user)->post(route('facility.submittals.resubmit', $s), [
            'note' => 'أرفقنا شهادة SASO', 'files' => [UploadedFile::fake()->create('saso.pdf', 100, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame(1, $s->current_revision);
        $this->assertSame('submitted', $s->status);
        $this->assertSame(2, $s->revisions()->count());
        $this->assertSame('revise_resubmit', $s->revisions()->where('revision', 0)->value('status'));

        $this->actingAs($user)->post(route('facility.submittals.review', $s), ['result' => 'approved_as_noted', 'review_note' => 'يراعى لون الفواصل'])->assertSessionHasNoErrors();
        $this->assertSame('approved_as_noted', $s->fresh()->status);
        // Approved submittals are not resubmitted
        $this->actingAs($user)->post(route('facility.submittals.resubmit', $s), ['note' => 'x'])->assertSessionHasErrors('note');

        $this->actingAs($user)->get(route('facility.submittals.show', $s))->assertOk()->assertSee('Rev 1')->assertSee('أرفق شهادة المطابقة');
        $this->actingAs($user)->get(route('facility.submittals.index'))->assertOk()->assertSee($s->number);
        $this->actingAs($user)->get(route('facility.submittals.files.download', $file))->assertOk();
    }

    public function test_boq_item_must_belong_to_the_chosen_project_and_drafts_can_be_deleted(): void
    {
        $user = $this->contractor();
        $a = $this->project($user);
        $b = $this->project($user);
        $itemB = BoqItem::create(['facility_id' => $b->facility_id, 'product_id' => $b->id, 'code' => '1', 'unit' => 'm3', 'quantity' => 1, 'unit_rate' => 1, 'sort' => 1]);
        $this->actingAs($user)->post(route('facility.submittals.store'), ['product_id' => $a->id, 'title' => 'x', 'boq_item_id' => $itemB->id])->assertSessionHasErrors('boq_item_id');
        $this->actingAs($user)->post(route('facility.submittals.store'), ['product_id' => $a->id, 'title' => 'x', 'files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertSessionHasErrors('files.0');

        $s = $this->submittal($user, $a);
        $path = MaterialSubmittalFile::sole()->path;
        $this->actingAs($user)->delete(route('facility.submittals.destroy', $s))->assertRedirect();
        $this->assertNull(MaterialSubmittal::find($s->id));
        Storage::disk('local')->assertMissing($path);

        $s2 = $this->submittal($user, $a, ['submit_now' => 1]);
        $this->assertSame('submitted', $s2->status);
        $this->actingAs($user)->delete(route('facility.submittals.destroy', $s2))->assertSessionHasErrors('status');
    }

    public function test_preparers_cannot_review_and_reviewers_are_notified(): void
    {
        $owner = $this->contractor();
        $project = $this->project($owner);
        $engineer = $this->member($owner, ['submittals.view', 'submittals.edit']);
        $consultant = $this->member($owner, ['submittals.view', 'submittals.review']);
        $viewer = $this->member($owner, ['submittals.view']);

        $s = $this->submittal($engineer, $project, ['submit_now' => 1]);
        $this->assertSame('submitted', $s->status);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $consultant->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $viewer->id)->count());

        $this->actingAs($engineer)->postJson(route('facility.submittals.review', $s), ['result' => 'approved'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('facility.submittals.review', $s), ['result' => 'approved'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('facility.submittals.store'), ['product_id' => $project->id, 'title' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->get(route('facility.submittals.show', $s))->assertOk();
        $this->assertSame('submitted', $s->fresh()->status);

        $this->actingAs($consultant)->post(route('facility.submittals.review', $s), ['result' => 'rejected', 'review_note' => 'غير مطابق'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $s->fresh()->status);
        // The preparer hears the result
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $engineer->id)->count());
    }

    public function test_companies_are_isolated(): void
    {
        $a = $this->contractor();
        $b = $this->contractor();
        $projectA = $this->project($a);
        $projectB = $this->project($b);
        $s = $this->submittal($a, $projectA);
        $file = MaterialSubmittalFile::sole();

        $this->actingAs($b)->get(route('facility.submittals.show', $s))->assertNotFound();
        $this->actingAs($b)->get(route('facility.submittals.files.download', $file))->assertNotFound();
        $this->actingAs($b)->post(route('facility.submittals.submit', $s))->assertNotFound();
        $this->actingAs($b)->delete(route('facility.submittals.destroy', $s))->assertNotFound();
        $this->actingAs($b)->get(route('facility.submittals.index'))->assertOk()->assertDontSee($s->number);
        // Another company's project cannot be used
        $this->actingAs($b)->post(route('facility.submittals.store'), ['product_id' => $projectA->id, 'title' => 'x'])->assertSessionHasErrors('product_id');
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertSame(0, MaterialSubmittal::where('facility_id', $projectB->facility_id)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\BusinessActivity;
use App\Models\Client;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every company form that has a translated name saves one row per language posted by the translations-repeater. */
class TranslationsRepeaterFormsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        FacilityAccess::ensureCatalog();

        return $user;
    }

    private function rows(string $title = 'name', string $ar = 'اسم', string $en = 'Name'): array
    {
        return [['locale' => 'ar', $title => $ar], ['locale' => 'en', $title => $en]];
    }

    public function test_supplier_and_client_save_every_language(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->post(route('facility.suppliers.store'), ['translations' => $this->rows('name', 'مورد', 'Supplier')])->assertSessionHasNoErrors();
        $supplier = Supplier::firstOrFail();
        $this->assertSame('مورد', $supplier->name);
        $this->assertEqualsCanonicalizing(['ar' => 'مورد', 'en' => 'Supplier'], $supplier->translations->pluck('name', 'locale')->all());

        // dropping a language removes it
        $this->actingAs($user)->put(route('facility.suppliers.update', $supplier), ['translations' => [['locale' => 'en', 'name' => 'Supplier Co']], 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['en' => 'Supplier Co'], $supplier->fresh()->translations->pluck('name', 'locale')->all());

        $this->actingAs($user)->post(route('facility.clients.store'), ['translations' => $this->rows('name', 'عميل', 'Client')])->assertSessionHasNoErrors();
        $this->assertSame(2, Client::firstOrFail()->translations()->count());
    }

    public function test_blank_names_are_refused_by_the_server_not_only_the_browser(): void
    {
        $user = $this->owner();

        // every row empty (spaces only)
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['translations' => [['locale' => 'ar', 'name' => '   ']]])->assertSessionHasErrors('translations');
        // a chosen extra language without text
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['translations' => [['locale' => 'ar', 'name' => 'مورد'], ['locale' => 'en', 'name' => '']]])->assertSessionHasErrors('translations');
        $this->assertSame(0, Supplier::count());

        // the main language may stay empty when another language carries the name
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['translations' => [['locale' => 'ar', 'name' => ''], ['locale' => 'en', 'name' => 'Supplier']]])->assertSessionHasNoErrors();
        $this->assertSame('Supplier', Supplier::firstOrFail()->name);
    }

    public function test_work_order_title_and_description_in_each_language(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'translations' => [
                ['locale' => 'ar', 'title' => 'أبواب', 'description' => 'وصف'],
                ['locale' => 'en', 'title' => 'Doors', 'description' => 'Desc'],
            ],
            'client_name' => 'عميل', 'priority' => 'normal',
            'items' => [['description' => 'باب', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $order = WorkOrder::firstOrFail();
        $this->assertSame('أبواب', $order->title);
        $this->assertSame('Doors', $order->translations->firstWhere('locale', 'en')->title);
        $this->assertSame('Desc', $order->translations->firstWhere('locale', 'en')->description);
    }

    public function test_role_gets_translated_display_names_and_keeps_its_key(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post(route('facility.roles.store'), [
            'translations' => [['locale' => 'ar', 'display_name' => 'مهندس موقع'], ['locale' => 'en', 'display_name' => 'Site Engineer']],
        ])->assertSessionHasNoErrors();

        $role = Role::where('name', 'مهندس موقع')->firstOrFail();
        $this->assertSame('Site Engineer', $role->translations->firstWhere('locale', 'en')->display_name);
    }

    public function test_project_title_is_saved_in_all_languages_on_create(): void
    {
        $user = $this->owner();
        $facility = $user->facilities()->first();
        $category = \App\Models\Category::whereHas('productLifecycleStages')->first() ?? \App\Models\Category::first();
        $city = \Illuminate\Support\Facades\DB::table('cities')->value('id');
        if (!$category || !$city) {
            $this->markTestSkipped('needs seeded category and city');
        }

        $this->actingAs($user)->post(route('facility.projects.store'), [
            'translations' => [['locale' => 'ar', 'title' => 'مشروع', 'description' => 'و'], ['locale' => 'en', 'title' => 'Project']],
            'category_id' => $category->id, 'city_id' => $city,
        ])->assertSessionHasNoErrors();

        $product = \App\Models\Product::where('facility_id', $facility->id)->latest('id')->firstOrFail();
        $this->assertEqualsCanonicalizing(['ar' => 'مشروع', 'en' => 'Project'], $product->translations->pluck('title', 'locale')->all());
    }
}

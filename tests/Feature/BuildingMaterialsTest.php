<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MaterialQuoteRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\MaterialCatalog;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A factory lists building materials on the products table; customers see them apart from properties and ask for quotes. */
class BuildingMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private function factory(): User
    {
        $categoryId = DB::table('facility_categories')->where('platform_mode', 'contracting')->value('id')
            ?? DB::table('facility_categories')->insertGetId(['name' => 'Factory', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->update(['facility_category_id' => $categoryId, 'owner_user_id' => $user->id]);
        FacilityAccess::ensureCatalog();

        return $user;
    }

    private function cityId(): int
    {
        return (int) (DB::table('cities')->value('id')
            ?? DB::table('cities')->insertGetId(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function marbleId(): int
    {
        MaterialCatalog::ensure();

        return (int) Category::where('system_key', 'material_marble')->value('id');
    }

    public function test_a_factory_adds_a_material_without_address_and_it_shows_in_the_catalogue_only(): void
    {
        $user = $this->factory();
        $this->cityId(); // a material takes the facility's city, or the first one
        $marble = $this->marbleId();
        $this->assertTrue(MaterialCatalog::isMaterialCategory($marble));

        $this->actingAs($user)->get(route('facility.products.create'))->assertOk()->assertSee('material-fields', false);
        $this->actingAs($user)->post(route('facility.products.store'), [
            'category_id' => $marble,
            'status_id' => DB::table('statuses')->value('id') ?? DB::table('statuses')->insertGetId(['name' => 'متاح', 'created_at' => now(), 'updated_at' => now()]),
            'title' => 'رخام كرارا', 'description' => 'رخام أبيض',
            'translations' => [['locale' => 'ar', 'title' => 'رخام كرارا', 'description' => 'رخام أبيض']],
            'sale_offer' => ['price' => 180], 'price_unit' => 'sqm', 'min_order_qty' => 50, 'lead_time_days' => 7,
            'availability' => 'in_stock',
            'main_image' => UploadedFile::fake()->image('m.jpg'),
        ])->assertSessionHasNoErrors();

        $product = Product::where('category_id', $marble)->latest('id')->firstOrFail();
        $this->assertTrue($product->isMaterial());
        $this->assertSame('sqm', $product->price_unit);
        $this->assertSame('180 ر.س / م²', $product->material_price_label);
        $product->forceFill(['is_active' => true, 'is_verified' => true])->save();

        $this->get(route('public.materials.index'))->assertOk()->assertSee('180 ر.س / م²');
        $this->get(route('public.products.show', $product))->assertOk()->assertSee('اطلب عرض سعر');
        $this->assertFalse(Product::withoutMaterials()->whereKey($product->id)->exists());

        // A property category is refused to a contracting company's products form
        $property = Category::create(['is_active' => true]);
        $this->actingAs($user)->post(route('facility.products.store'), ['category_id' => $property->id, 'title' => 'x'])
            ->assertSessionHasErrors('category_id');
    }

    public function test_a_quote_request_is_saved_and_its_contact_details_stay_with_the_admin(): void
    {
        $user = $this->factory();
        $facility = $user->facilities()->first();
        $product = Product::create(['facility_id' => $facility->id, 'category_id' => $this->marbleId(), 'city_id' => $this->cityId(),
            'price_unit' => 'sqm', 'price_on_request' => true, 'is_verified' => true]);
        $product->forceFill(['is_active' => true])->save();

        $this->post(route('public.materials.quote', $product), ['name' => 'عميل', 'phone' => '0551234567', 'quantity' => 120])
            ->assertSessionHasErrors('consent');
        $this->post(route('public.materials.quote', $product), ['name' => 'عميل', 'phone' => '0551234567', 'quantity' => 120, 'consent' => 1])
            ->assertRedirect(route('public.products.show', $product));

        $quote = MaterialQuoteRequest::firstOrFail();
        $this->assertSame($facility->id, $quote->facility_id);
        $this->actingAs($user)->get(route('facility.material-quotes.index'))->assertOk()->assertDontSee('0551234567');
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $user->id]);
    }
}

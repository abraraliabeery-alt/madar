<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityAttributesTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge(['name' => 'حقل فريد 777', 'type' => 'text', 'entity_type' => 'product'], $over);
    }

    public function test_facility_creates_its_own_attribute_and_it_is_scoped_to_it(): void
    {
        $owner = $this->makeFacilityUser();
        $facility = $owner->facilities()->first();

        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload(['required' => 1]))
            ->assertRedirect(route('facility.attributes.index'));

        $attr = Attribute::where('facility_id', $facility->id)->firstOrFail();
        $this->assertTrue($attr->required);
        $this->assertTrue($attr->is_active);
        $this->assertSame('حقل فريد 777', $attr->translations()->first()->name);
        $this->actingAs($owner)->get(route('facility.attributes.index'))->assertOk()->assertSee('حقل فريد 777');
    }

    public function test_other_facility_cannot_see_edit_or_delete_it(): void
    {
        $owner = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload());
        $attr = Attribute::where('facility_id', $owner->facilities()->first()->id)->firstOrFail();

        $this->actingAs($other)->get(route('facility.attributes.index'))->assertOk()->assertDontSee('حقل فريد 777');
        $this->actingAs($other)->put(route('facility.attributes.update', $attr), $this->payload(['name' => 'hijacked']))->assertNotFound();
        $this->actingAs($other)->delete(route('facility.attributes.destroy', $attr))->assertNotFound();
        $this->assertSame('حقل فريد 777', $attr->translations()->first()->name);
        $this->assertDatabaseHas('attributes', ['id' => $attr->id]);
    }

    public function test_by_category_returns_global_and_own_but_never_another_facilitys(): void
    {
        $owner = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $category = Category::factory()->create();

        $global = Attribute::factory()->create(['category_id' => $category->id, 'is_active' => true]);
        $global->translations()->create(['locale' => app()->getLocale(), 'name' => 'عام']);
        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload(['name' => 'خاص بي', 'category_id' => $category->id]));
        $this->actingAs($other)->post(route('facility.attributes.store'), $this->payload(['name' => 'خاص بالغير', 'category_id' => $category->id]));

        $names = collect($this->actingAs($owner)->getJson(route('facility.attributes.by-category', ['category_id' => $category->id]))
            ->assertOk()->json('data'))->pluck('name')->all();

        $this->assertContains('عام', $names);
        $this->assertContains('خاص بي', $names);
        $this->assertNotContains('خاص بالغير', $names);
    }

    public function test_public_api_exposes_only_platform_wide_attributes(): void
    {
        $owner = $this->makeFacilityUser();
        $category = Category::factory()->create();
        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload(['name' => 'سري', 'category_id' => $category->id]));

        $json = $this->getJson("/api/v1/attributes/by-category?category_id={$category->id}")->assertOk()->json('data');
        $this->assertSame([], $json);
        $this->assertNotContains('سري', collect($this->getJson('/api/v1/attributes')->json('data'))->pluck('name')->all());
    }

    public function test_attribute_with_data_cannot_be_deleted_only_deactivated(): void
    {
        $owner = $this->makeFacilityUser();
        $product = $this->makeActiveProduct();
        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload());
        $attr = Attribute::where('facility_id', $owner->facilities()->first()->id)->firstOrFail();
        $product->forceFill(['facility_id' => $attr->facility_id])->save();
        \App\Support\ProductAttributes::set($product, [$attr->id => 'X']);

        $this->actingAs($owner)->delete(route('facility.attributes.destroy', $attr))->assertSessionHasErrors();
        $this->assertDatabaseHas('attributes', ['id' => $attr->id]);

        $this->actingAs($owner)->put(route('facility.attributes.update', $attr), $this->payload(['is_active' => 0]));
        $this->assertFalse($attr->fresh()->is_active);
    }

    public function test_invalid_type_is_rejected(): void
    {
        $owner = $this->makeFacilityUser();
        $before = Attribute::count();
        $this->actingAs($owner)->post(route('facility.attributes.store'), $this->payload(['type' => 'colour']))->assertSessionHasErrors('type');
        $this->assertSame($before, Attribute::count());
    }
}

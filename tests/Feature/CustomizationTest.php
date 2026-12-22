<?php

namespace Tests\Feature;

use App\Models\Facility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomizationTest extends TestCase
{
    use RefreshDatabase;

    // رفع الشعار يخزن مسارا نسبيا لا URL — حتى لا يكسره asset('storage/') في العرض
    public function test_logo_upload_stores_relative_path(): void
    {
        Storage::fake('public');
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();

        $this->actingAs($user)->put(route('facility.customization.update', $facility), [
            'logo' => UploadedFile::fake()->image('logo.png', 200, 100),
        ])->assertRedirect();

        $path = $facility->fresh()->getRawOriginal('logo_path');
        $this->assertNotNull($path);
        $this->assertStringStartsWith('facility-customization/logos/', $path);
        $this->assertStringNotContainsString('http', $path);
        Storage::disk('public')->assertExists($path);
        // الـ accessor يبني عنوانا صالحا عبر storage/
        $this->assertStringContainsString('/storage/' . $path, $facility->fresh()->logo_url);
    }

    // رفع خلفية الهيرو يخزن مسارا نسبيا ويعرضه الـ accessor كعنوان صحيح
    public function test_hero_image_stores_relative_path_and_builds_url(): void
    {
        Storage::fake('public');
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();

        $this->actingAs($user)->put(route('facility.customization.update', $facility), [
            'hero_background_image' => UploadedFile::fake()->image('hero.jpg', 1200, 600),
        ])->assertRedirect();

        $fresh = $facility->fresh();
        $this->assertEquals('image', $fresh->hero_background_type);
        $path = $fresh->getRawOriginal('hero_background_value');
        $this->assertStringNotContainsString('http', (string) $path);
        $this->assertStringContainsString('/storage/' . $path, (string) $fresh->hero_background_url);
        $this->assertStringContainsString('storage/', $fresh->hero_background_style);
    }

    // المعاينة تطبق الألوان والأقسام غير المحفوظة من النموذج
    public function test_preview_applies_unsaved_form_values(): void
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();

        $response = $this->actingAs($user)->get(
            route('facility.customization.preview', $facility) . '?' . http_build_query([
                'primary_color' => '#123abc',
                'sections' => ['tpl_hero' => '1', 'tpl_contact' => '0'],
                'custom_css' => '.x{color:red}',
            ])
        );

        $response->assertOk();
        $response->assertSee('#123abc', false);
        $response->assertSee('.x{color:red}', false);
    }

    // القيم القديمة المكسورة (URL بلا storage) لا تتضاعف في الـ accessor
    public function test_hero_url_accessor_passes_through_legacy_urls(): void
    {
        $facility = new Facility();
        $facility->setRawAttributes([
            'hero_background_type' => 'image',
            'hero_background_value' => 'http://127.0.0.1:8000/legacy/hero.jpg',
        ], true);

        $this->assertEquals('http://127.0.0.1:8000/legacy/hero.jpg', $facility->hero_background_url);
    }
}

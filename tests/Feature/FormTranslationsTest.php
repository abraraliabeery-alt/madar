<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\Facility;
use App\Models\ReProject;
use App\Models\User;
use App\Services\RealEstateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Forms moved to the translations component: each language keeps its own text, the Arabic card fills the record's own columns. */
class FormTranslationsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->user->id]);
        $this->actingAs($this->user);
        if (!DB::table('cities')->where('is_active', true)->exists()) {
            DB::table('cities')->insert(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_development_project_keeps_a_name_per_language(): void
    {
        $this->post(route('facility.accounting.real-estate.store'), [
            'code' => 'TR-1',
            'translations' => [
                ['locale' => 'ar', 'title' => 'برج الترجمة', 'description' => 'وصف عربي'],
                ['locale' => 'en', 'title' => 'Translation Tower', 'description' => 'English text'],
            ],
        ])->assertSessionHasNoErrors();

        $project = ReProject::where('code', 'TR-1')->firstOrFail();
        $titles = $project->product->translations()->pluck('title', 'locale')->all();
        $this->assertSame(['ar' => 'برج الترجمة', 'en' => 'Translation Tower'], collect($titles)->sortKeys()->all());

        $this->put(route('facility.accounting.real-estate.update', $project), [
            'translations' => [['locale' => 'ar', 'title' => 'برج الترجمة 2']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['ar' => 'برج الترجمة 2'], $project->product->translations()->pluck('title', 'locale')->all());
    }

    public function test_development_project_needs_a_name_or_an_existing_project(): void
    {
        $this->post(route('facility.accounting.real-estate.store'), ['code' => 'TR-2', 'translations' => [['locale' => 'ar', 'title' => '']]])
            ->assertSessionHasErrors('translations');
        $this->assertFalse(ReProject::where('code', 'TR-2')->exists());
    }

    public function test_accounting_period_saves_each_language(): void
    {
        $this->post(route('facility.accounting.periods.store'), [
            'period_type' => 'monthly', 'start_date' => '2031-01-01', 'end_date' => '2031-01-31',
            'translations' => [
                ['locale' => 'ar', 'period_name' => 'يناير 2031', 'notes' => 'ملاحظة'],
                ['locale' => 'en', 'period_name' => 'January 2031'],
            ],
        ])->assertSessionHasNoErrors();

        $period = AccountingPeriod::where('facility_id', $this->facility->id)->latest('id')->firstOrFail();
        $this->assertSame('يناير 2031', $period->period_name);
        $this->assertSame('ملاحظة', $period->notes);
        $this->assertSame('January 2031', $period->tr('period_name', 'en'));
    }

    public function test_form_assist_is_for_signed_in_users_only(): void
    {
        auth()->logout();
        $this->postJson(route('form-assist.translate'), ['language' => 'en', 'fields' => ['name' => 'مرحبا']])->assertStatus(401);
    }
}

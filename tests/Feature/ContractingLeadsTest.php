<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Quote;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Leads in a contracting company, converted to a quotation or a tender, permissions and isolation. */
class ContractingLeadsTest extends TestCase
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

    private function lead(User $user): Lead
    {
        $this->actingAs($user)->post(route('facility.leads.store'), [
            'name' => 'شركة الريان', 'phone' => '0551234567', 'email' => 'ryan@example.com', 'stage' => 'new',
            'project_type' => 'فيلا سكنية', 'location' => 'الرياض - حي النرجس', 'budget' => 1500000,
        ])->assertSessionHasNoErrors();

        return Lead::where('facility_id', $user->facilities()->first()->id)->latest('id')->firstOrFail();
    }

    public function test_a_contracting_company_has_leads_and_converts_one_to_a_quote(): void
    {
        $user = $this->contractor();
        $this->actingAs($user)->get(route('facility.leads.index'))->assertOk();
        $this->actingAs($user)->get(route('facility.leads.create'))->assertOk()->assertSee('project_type', false)->assertDontSee('name="interest_type"', false);
        $lead = $this->lead($user);
        $this->assertSame('فيلا سكنية', $lead->project_type);
        $this->actingAs($user)->get(route('facility.leads.show', $lead))->assertOk()->assertSee(__('تحويل إلى عرض سعر'))->assertSee(__('تحويل إلى مناقصة'));

        $this->actingAs($user)->post(route('facility.leads.convert-quote', $lead))->assertRedirect();
        $lead->refresh();
        $quote = Quote::findOrFail($lead->quote_id);
        $this->assertSame('شركة الريان', $quote->client_name);
        $this->assertSame('0551234567', $quote->client_phone);
        $this->assertStringContainsString('فيلا سكنية', $quote->title);
        $this->assertSame('draft', $quote->status instanceof \BackedEnum ? $quote->status->value : $quote->status);
        $this->assertSame('negotiation', $lead->stage);
        // Converting again opens the same quote
        $this->actingAs($user)->post(route('facility.leads.convert-quote', $lead))->assertRedirect(route('facility.quotes.edit', $quote));
        $this->assertSame(1, Quote::where('facility_id', $lead->facility_id)->count());
    }

    public function test_a_lead_links_to_the_tender_created_from_it(): void
    {
        // no outside AI call in tests
        $this->mock(\App\Services\AI\TenderExtractionService::class, fn ($m) => $m->shouldReceive('analyze')->andReturn(['summary' => 'ok']));
        $user = $this->contractor();
        $lead = $this->lead($user);
        $this->actingAs($user)->get(route('facility.tenders.create', ['lead_id' => $lead->id]))->assertOk()->assertSee('name="lead_id"', false)->assertSee('شركة الريان');
        $this->actingAs($user)->post(route('facility.tenders.store'), [
            'title' => 'مناقصة فيلا النرجس', 'content' => 'نطاق الأعمال: إنشاء فيلا سكنية دورين وملحق', 'lead_id' => $lead->id,
        ])->assertSessionHasNoErrors();
        $lead->refresh();
        $this->assertNotNull($lead->facility_tender_id);
        $this->assertSame('مناقصة فيلا النرجس', $lead->tender->title);
        $this->actingAs($user)->get(route('facility.leads.show', $lead))->assertOk()->assertSee(route('facility.tenders.show', $lead->tender), false);
    }

    public function test_stage_moves_are_logged_and_a_lost_lead_needs_its_reason(): void
    {
        $user = $this->contractor();
        $lead = $this->lead($user);

        $this->actingAs($user)->patchJson(route('facility.leads.update-stage', $lead), ['stage' => 'contacted'])->assertOk();
        $this->assertStringContainsString(__('تم التواصل'), $lead->activities()->first()->body);

        // Lost without a reason is refused, from the board and from the form
        $this->actingAs($user)->patchJson(route('facility.leads.update-stage', $lead), ['stage' => 'lost'])->assertJsonValidationErrors('lost_reason');
        $this->actingAs($user)->put(route('facility.leads.update', $lead), ['name' => $lead->name, 'stage' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->assertSame('contacted', $lead->fresh()->stage);

        $this->actingAs($user)->patchJson(route('facility.leads.update-stage', $lead), ['stage' => 'lost', 'lost_reason' => 'price'])->assertOk();
        $this->assertSame('price', $lead->fresh()->lost_reason);
        $this->assertStringContainsString(__('السعر'), $lead->activities()->first()->body);
        $this->actingAs($user)->get(route('facility.leads.show', $lead))->assertOk()->assertSee(__('سبب الخسارة'));
        $this->actingAs($user)->get(route('facility.leads.report'))->assertOk()->assertSee(__('أسباب الخسارة'))->assertViewHas('lostReasons', fn ($r) => $r['price'] === 1);

        // Reopened: the reason goes with the lost stage
        $this->actingAs($user)->patchJson(route('facility.leads.update-stage', $lead), ['stage' => 'negotiation', 'lost_reason' => 'price'])->assertOk();
        $this->assertNull($lead->fresh()->lost_reason);
        $this->actingAs($user)->get(route('facility.leads.report'))->assertViewHas('openValue', 1500000.0)->assertViewHas('wonValue', 0.0);
    }

    public function test_an_overdue_follow_up_counts_as_due_until_it_is_done(): void
    {
        $user = $this->contractor();
        $lead = $this->lead($user);
        $due = fn () => $this->actingAs($user)->get(route('facility.leads.index'))->assertOk()->viewData('stats')['due_followups'];

        $this->actingAs($user)->post(route('facility.leads.activities.store', $lead), ['type' => 'follow_up', 'body' => 'اتصال', 'follow_up_at' => now()->addDay()->toDateTimeString()]);
        $this->assertSame(0, $due());
        $this->actingAs($user)->post(route('facility.leads.activities.store', $lead), ['type' => 'follow_up', 'body' => 'متأخرة', 'follow_up_at' => now()->subDay()->toDateTimeString()]);
        $this->assertSame(1, $due());

        $overdue = $lead->nextFollowUp()->first();
        $this->assertSame('متأخرة', $overdue->body);
        $this->actingAs($user)->patch(route('facility.leads.activities.complete', [$lead, $overdue]))->assertRedirect();
        $this->assertNotNull($overdue->fresh()->completed_at);
        $this->assertSame(0, $due());

        // Another company cannot close it, nor through one of its own leads
        $other = $this->contractor();
        $pending = $lead->nextFollowUp()->first();
        $this->actingAs($other)->patch(route('facility.leads.activities.complete', [$lead, $pending]))->assertNotFound();
        $this->actingAs($other)->patch(route('facility.leads.activities.complete', [$this->lead($other), $pending]))->assertNotFound();
        $this->assertNull($pending->fresh()->completed_at);
    }

    public function test_a_second_lead_with_the_same_phone_is_saved_with_a_notice(): void
    {
        $user = $this->contractor();
        $this->lead($user);
        $this->actingAs($user)->post(route('facility.leads.store'), ['name' => 'الريان مكرر', 'phone' => '0551234567', 'stage' => 'new'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'شركة الريان'));
        $this->assertSame(2, Lead::where('phone', '0551234567')->count());
        // The same phone in another company is not a duplicate
        $this->actingAs($this->contractor())->post(route('facility.leads.store'), ['name' => 'غير', 'phone' => '0551234567', 'stage' => 'new'])
            ->assertSessionHas('success', __('تم إضافة العميل المحتمل بنجاح'));
    }

    public function test_permissions_and_isolation(): void
    {
        $this->mock(\App\Services\AI\TenderExtractionService::class, fn ($m) => $m->shouldReceive('analyze')->andReturn([]));
        $a = $this->contractor();
        $b = $this->contractor();
        $lead = $this->lead($a);

        // Another company: no access to the lead, cannot convert it, cannot attach it to its own tender
        $this->actingAs($b)->get(route('facility.leads.show', $lead))->assertNotFound();
        $this->actingAs($b)->post(route('facility.leads.convert-quote', $lead))->assertNotFound();
        $this->actingAs($b)->post(route('facility.tenders.store'), ['title' => 'x', 'content' => 'y', 'lead_id' => $lead->id])->assertSessionHasErrors('lead_id');
        $this->actingAs($b)->get(route('facility.tenders.create', ['lead_id' => $lead->id]))->assertOk()->assertDontSee('شركة الريان');
        // Nor assign it to someone outside the company
        $this->actingAs($a)->post(route('facility.leads.store'), ['name' => 'x', 'stage' => 'new', 'assigned_to' => $b->id])->assertSessionHasErrors('assigned_to');
        $this->assertNull($lead->fresh()->quote_id);

        // A sales member with leads but no quotation rights cannot convert
        $sales = $this->member($a, ['leads.view', 'leads.edit']);
        $this->actingAs($sales)->get(route('facility.leads.index'))->assertOk();
        $this->actingAs($sales)->post(route('facility.leads.convert-quote', $lead))->assertForbidden();
        // A viewer cannot add leads
        $viewer = $this->member($a, ['leads.view']);
        $this->actingAs($viewer)->postJson(route('facility.leads.store'), ['name' => 'x', 'stage' => 'new'])->assertForbidden();
        // Real-estate roles keep their old access through bookings.*
        $booking = $this->member($a, ['bookings.view']);
        $this->actingAs($booking)->get(route('facility.leads.index'))->assertOk();
    }
}

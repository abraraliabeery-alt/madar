<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Launch acceptance checks for roles: a page or action outside the role is refused on the
 * server and changes nothing, another company's records stay closed, a member limited to
 * assigned projects can't reach other projects, a revoked permission stops at once, and
 * search and the pages only show what the role allows.
 */
class RoleAccessAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Facility $facility;
    private int $cityId;

    protected function setUp(): void
    {
        parent::setUp();
        $categoryId = DB::table('facility_categories')->insertGetId([
            'name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->owner = $this->makeFacilityUser();
        $this->facility = $this->owner->facilities()->firstOrFail();
        $this->facility->update(['facility_category_id' => $categoryId, 'owner_user_id' => $this->owner->id]);
        \App\Support\ContractingLedger::ensureAll($this->facility->id);
        FacilityAccess::ensureCatalog();
        $this->cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function role(array $permissions, string $scope = 'all'): Role
    {
        $role = Role::create(['facility_id' => $this->facility->id, 'name' => 'r' . uniqid(), 'is_active' => true, 'project_scope' => $scope]);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', $permissions)->pluck('id'));

        return $role;
    }

    private function member(Role $role): User
    {
        $user = $this->makeUser('member');
        $user->facilities()->attach($this->facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $user->id, 'facility_id' => $this->facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function project(): Product
    {
        $p = new Product();
        $p->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->owner->id, 'city_id' => $this->cityId, 'is_active' => true]);
        $p->save();

        return $p;
    }

    private function po(): PurchaseOrder
    {
        return PurchaseOrder::create([
            'facility_id' => $this->facility->id, 'supplier_name' => 'Local Supplier', 'reference' => 'PO-' . uniqid(),
            'status' => 'draft', 'currency' => 'SAR', 'subtotal' => 100, 'tax_rate' => 15, 'tax_amount' => 15, 'total' => 115,
        ]);
    }

    public function test_page_outside_the_role_is_refused_with_a_clear_message(): void
    {
        $buyer = $this->member($this->role(['procurement.view', 'procurement.edit']));

        $this->actingAs($buyer)->get(route('facility.invoices.index'))
            ->assertRedirect(route('facility.users.employee-dashboard'))
            ->assertSessionHas('error', __('دورك لا يسمح بهذه الصفحة. تواصل مع مدير المنشأة.'));
        $this->actingAs($buyer)->getJson(route('facility.invoices.index'))->assertForbidden();
    }

    public function test_view_only_role_cannot_open_create_or_edit_forms(): void
    {
        $viewer = $this->member($this->role(['procurement.view', 'invoices.view']));

        $this->actingAs($viewer)->get(route('facility.procurement.index'))->assertOk();
        $this->actingAs($viewer)->get(route('facility.procurement.create'))->assertRedirect();
        $this->actingAs($viewer)->get(route('facility.invoices.create'))->assertRedirect();
    }

    public function test_action_without_permission_is_refused_and_changes_nothing(): void
    {
        $viewer = $this->member($this->role(['procurement.view']));
        $po = $this->po();

        $this->actingAs($viewer)->post(route('facility.procurement.send', $po))->assertRedirect();
        $this->assertSame('draft', $po->fresh()->status);
    }

    public function test_pages_hide_actions_the_role_cannot_take(): void
    {
        $viewer = $this->member($this->role(['procurement.view']));
        $this->po();

        $this->actingAs($viewer)->get(route('facility.procurement.index'))->assertOk()
            ->assertDontSee(route('facility.procurement.create'), false);

        $buyer = $this->member($this->role(['procurement.view', 'procurement.edit']));
        $this->actingAs($buyer)->get(route('facility.procurement.index'))->assertOk()
            ->assertSee(route('facility.procurement.create'), false);
    }

    public function test_another_companys_records_stay_closed_even_to_their_creator(): void
    {
        $other = $this->makeFacilityUser()->facilities()->firstOrFail();
        $account = ChartOfAccount::create([
            'facility_id' => $other->id, 'account_code' => '9999', 'account_name_ar' => 'أخرى', 'account_name_en' => 'Other', 'account_type' => 'asset',
            'is_active' => true, 'created_by' => $this->owner->id,
        ]);

        $this->actingAs($this->owner)->get(route('facility.accounting.chart-of-accounts.show', $account))->assertForbidden();
        $this->actingAs($this->owner)->get(route('facility.accounting.chart-of-accounts.edit', $account))->assertForbidden();
    }

    public function test_member_limited_to_assigned_projects_cannot_reach_other_projects(): void
    {
        $mine = $this->project();
        $other = $this->project();
        $engineer = $this->member($this->role(['contracting.projects.view'], 'assigned'));
        DB::table('product_user_relations')->insert(['product_id' => $mine->id, 'user_id' => $engineer->id, 'relation_type' => FacilityAccess::PROJECT_MEMBER, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($engineer)->get(route('facility.projects.show', $mine))->assertOk();
        $this->actingAs($engineer)->get(route('facility.projects.show', $other))->assertRedirect()
            ->assertSessionHas('error', __('هذا المشروع خارج المشاريع المسندة لك. تواصل مع مدير المنشأة.'));
    }

    public function test_revoked_permission_stops_access_on_the_next_request(): void
    {
        $role = $this->role(['procurement.view']);
        $buyer = $this->member($role);
        $this->actingAs($buyer)->get(route('facility.procurement.index'))->assertOk();

        $this->actingAs($this->owner)->put(route('facility.roles.update', $role), ['name' => $role->name, 'permissions' => []])->assertRedirect();
        FacilityAccess::flush();

        $this->actingAs($buyer)->get(route('facility.procurement.index'))->assertRedirect();
    }

    public function test_search_only_returns_what_the_role_may_open(): void
    {
        $po = $this->po();
        $viewer = $this->member($this->role(['invoices.view']));
        $buyer = $this->member($this->role(['procurement.view']));

        $this->actingAs($viewer)->getJson(route('facility.search', ['q' => $po->reference]))->assertOk()
            ->assertJsonMissing(['url' => route('facility.procurement.show', $po)]);
        $this->actingAs($buyer)->getJson(route('facility.search', ['q' => $po->reference]))->assertOk()
            ->assertJsonFragment(['url' => route('facility.procurement.show', $po)]);
    }

    public function test_project_financials_and_team_pay_need_their_own_permissions(): void
    {
        $viewer = $this->member($this->role(['contracting.projects.view']));

        $this->actingAs($viewer)->get(route('facility.projects.financial'))->assertRedirect();
        $this->actingAs($viewer)->get(route('facility.projects.report'))->assertOk()->assertDontSee(__('الصرف لكل مشروع'));
        $this->actingAs($this->owner)->get(route('facility.projects.report'))->assertOk()->assertSee(__('الصرف لكل مشروع'));
    }

    public function test_role_changes_are_audited_and_an_empty_role_warns(): void
    {
        $empty = $this->role([]);
        $member = $this->member($this->role(['procurement.view']));

        $this->actingAs($this->owner)->post(route('facility.users.assign-role', $member), ['role_id' => $empty->id])
            ->assertSessionHas('warning');
        $this->assertDatabaseHas('audit_logs', ['facility_id' => $this->facility->id, 'event' => 'roles', 'auditable_id' => $member->id]);
    }
}

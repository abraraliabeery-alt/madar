<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\ApprovalLimit;
use App\Models\Facility;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Audit trail, project-level access and amount-based approval limits. */
class LargeCompanyControlsTest extends TestCase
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

    private function project(): Product
    {
        $p = new Product();
        $p->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->owner->id, 'city_id' => $this->cityId, 'is_active' => true]);
        $p->save();

        return $p;
    }

    private function role(string $name, array $permissions, string $scope = 'all', array $limits = []): Role
    {
        $role = Role::create(['facility_id' => $this->facility->id, 'name' => $name, 'is_active' => true, 'project_scope' => $scope]);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', $permissions)->pluck('id'));
        foreach ($limits as $type => $max) {
            ApprovalLimit::create(['facility_id' => $this->facility->id, 'role_id' => $role->id, 'document_type' => $type, 'max_amount' => $max]);
        }

        return $role;
    }

    private function member(Role $role): User
    {
        $user = $this->makeUser('member');
        $user->facilities()->attach($this->facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $user->id, 'facility_id' => $this->facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function draftPo(float $subtotal): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'facility_id' => $this->facility->id, 'supplier_name' => 'Local Supplier', 'reference' => 'PO-' . uniqid(),
            'status' => 'draft', 'currency' => 'SAR', 'subtotal' => $subtotal, 'tax_rate' => 15,
            'tax_amount' => $subtotal * 0.15, 'total' => $subtotal * 1.15,
        ]);
        $po->items()->create(['description' => 'Steel', 'unit' => 'ton', 'quantity' => 1, 'unit_price' => $subtotal, 'total' => $subtotal]);

        return $po;
    }

    private function fresh(): void
    {
        FacilityAccess::flush();
        auth()->forgetGuards();
    }

    // ---------------------------------------------------------------- audit trail

    public function test_changes_are_recorded_with_old_and_new_values(): void
    {
        $this->actingAs($this->owner);
        $po = $this->draftPo(1000);
        $po->update(['subtotal' => 1500, 'total' => 1725]);
        $po->delete();

        $logs = DB::table('audit_logs')->where('auditable_type', PurchaseOrder::class)->where('auditable_id', $po->id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('event')->all());
        $update = $logs[1];
        $this->assertEquals(1000, json_decode($update->old_values, true)['subtotal']);
        $this->assertEquals(1500, json_decode($update->new_values, true)['subtotal']);
        $this->assertSame($this->owner->id, (int) $update->user_id);
        $this->assertSame($this->facility->id, (int) $update->facility_id);

        $this->get(route('facility.audit.index', ['type' => 'PurchaseOrder', 'id' => $po->id]))->assertOk()->assertSee($po->reference, false);
    }

    public function test_audit_page_is_owner_or_audit_permission_only_and_scoped_to_facility(): void
    {
        $plain = $this->member($this->role('Engineer', ['contracting.projects.view']));
        $this->actingAs($plain)->get(route('facility.audit.index'))->assertRedirect();

        $this->fresh();
        $auditor = $this->member($this->role('Auditor', ['audit.view']));
        // Another company's change must not show
        DB::table('audit_logs')->insert(['facility_id' => $this->facility->id + 999, 'auditable_type' => PurchaseOrder::class, 'auditable_id' => 1, 'event' => 'updated', 'new_values' => json_encode(['reference' => 'OTHER-CO-SECRET']), 'created_at' => now()]);
        $this->actingAs($auditor)->get(route('facility.audit.index'))->assertOk()->assertDontSee('OTHER-CO-SECRET');
    }

    public function test_role_permission_changes_are_audited(): void
    {
        $role = $this->role('Accountant', ['invoices.view']);
        $this->actingAs($this->owner)->put(route('facility.roles.update', $role), ['name' => 'Accountant', 'permissions' => ['invoices.view', 'payments.edit']]);
        $log = DB::table('audit_logs')->where('auditable_type', Role::class)->where('auditable_id', $role->id)->where('event', 'permissions')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString(FacilityAccess::CATALOG['payments.edit'][0], $log->new_values);
    }

    // ---------------------------------------------------------------- project scope

    public function test_assigned_only_member_sees_just_their_projects(): void
    {
        $mine = $this->project();
        $other = $this->project();
        $engineer = $this->member($this->role('Site engineer', ['contracting.projects.view', 'procurement.view'], 'assigned'));
        DB::table('product_user_relations')->insert(['product_id' => $mine->id, 'user_id' => $engineer->id, 'relation_type' => FacilityAccess::PROJECT_MEMBER, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($engineer);
        $this->get(route('facility.projects.show', $mine))->assertOk();
        $this->get(route('facility.projects.show', $other))->assertRedirect();
        $this->assertSame([$mine->id], FacilityAccess::visibleProjectIds($engineer));

        // Documents of another project are closed too
        $po = $this->draftPo(100);
        $po->update(['product_id' => $other->id]);
        $this->get(route('facility.procurement.show', $po))->assertRedirect();
    }

    public function test_all_projects_role_and_owner_are_not_limited(): void
    {
        $p = $this->project();
        $pm = $this->member($this->role('PM', ['contracting.projects.view']));
        $this->actingAs($pm)->get(route('facility.projects.show', $p))->assertOk();
        $this->assertNull(FacilityAccess::visibleProjectIds($pm));
        $this->assertNull(FacilityAccess::visibleProjectIds($this->owner));
    }

    public function test_owner_assigns_project_members(): void
    {
        $p = $this->project();
        $engineer = $this->member($this->role('Site engineer', ['contracting.projects.view'], 'assigned'));
        $this->actingAs($this->owner)->post(route('facility.projects.members.store', $p), ['user_id' => $engineer->id])->assertRedirect();
        $this->assertTrue(FacilityAccess::canSeeProject($engineer, $p->id));
        $this->actingAs($this->owner)->delete(route('facility.projects.members.destroy', [$p, $engineer]))->assertRedirect();
        FacilityAccess::flush();
        $this->assertFalse(FacilityAccess::canSeeProject($engineer, $p->id));
    }

    // ---------------------------------------------------------------- approval limits

    public function test_subcontract_voucher_waits_for_supplier_payment_approval(): void
    {
        $this->actingAs($this->owner);
        $fid = $this->facility->id;
        if (!\App\Models\ChartOfAccount::forCode($fid, '1100')) {
            \App\Models\ChartOfAccount::createDefaultAccounts($fid, $this->owner->id);
        }
        $sub = \App\Models\Subcontract::create([
            'facility_id' => $fid, 'product_id' => $this->project()->id, 'value' => 10000, 'retention_rate' => 0,
        ]);
        $service = app(\App\Services\ContractingService::class);
        $bill = $service->approve($service->createSubcontractCertificate($sub, 100, null, null))->invoice;
        $data = [
            'kind' => 'payment', 'invoice_id' => $bill->id, 'expected_balance' => $bill->remaining_amount,
            'amount' => 4000, 'voucher_date' => today()->toDateString(), 'method' => 'cash',
            'cash_account_id' => \App\Models\ChartOfAccount::forCode($fid, '1100')->id,
            'translations' => [['locale' => 'ar', 'party_name' => 'مقاول تجريبي']],
        ];
        $url = route('facility.accounting.vouchers.store');
        $viewer = $this->member($this->role('Accounting only', ['accounting.edit']));
        $this->actingAs($viewer)->post($url, $data)->assertForbidden();
        $payer = $this->member($this->role('Payer', ['accounting.edit', 'payments.edit'], 'all', ['supplier_payment' => 500]));
        $this->actingAs($payer)->post($url, $data)->assertSessionHasNoErrors();
        $approval = Approval::where('approvable_id', $bill->id)->where('type', 'supplier_payment')->sole();
        $this->assertSame('pending', $approval->status);
        $this->assertEquals(0, $bill->refresh()->paid_amount);
        $this->assertSame(0, $bill->payments()->count());
        $this->actingAs($this->owner)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $approval->fresh()->status);
        $this->assertEquals(4000, $bill->refresh()->paid_amount);
        $this->assertSame(1, $bill->payments()->count());
    }


    public function test_purchase_order_above_limit_waits_for_approval_then_runs(): void
    {
        $buyer = $this->member($this->role('Buyer', ['procurement.edit'], 'all', ['purchase_order' => 10000]));
        $pm = $this->member($this->role('PM', ['procurement.edit'], 'all', ['purchase_order' => 50000]));
        $po = $this->draftPo(20000); // 23,000 with VAT

        // Within limit: goes straight through
        $small = $this->draftPo(5000);
        $this->actingAs($buyer)->post(route('facility.procurement.send', $small));
        $this->assertSame('sent', $small->fresh()->status);

        // Above limit: held, request created
        $this->actingAs($buyer)->post(route('facility.procurement.send', $po))->assertSessionHas('success');
        $this->assertSame('draft', $po->fresh()->status);
        $approval = Approval::where('approvable_id', $po->id)->where('type', 'purchase_order')->firstOrFail();
        $this->assertSame('pending', $approval->status);

        // The requester can't approve their own request
        $this->actingAs($buyer)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'approved'])->assertSessionHasErrors();
        $this->assertSame('draft', $po->fresh()->status);

        // A higher limit approves: the order is sent automatically
        $this->fresh();
        $this->actingAs($pm)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'approved'])->assertSessionHas('success');
        $this->assertSame('approved', $approval->fresh()->status);
        $this->assertSame('sent', $po->fresh()->status);
        $this->assertTrue(DB::table('notifications')->where('notifiable_id', $buyer->id)->where('type', 'approval.request')->exists());
    }

    public function test_chain_climbs_to_the_owner_when_middle_limit_is_not_enough(): void
    {
        $buyer = $this->member($this->role('Buyer', ['procurement.edit'], 'all', ['purchase_order' => 10000]));
        $pm = $this->member($this->role('PM', ['procurement.edit'], 'all', ['purchase_order' => 50000]));
        $po = $this->draftPo(100000);

        $this->actingAs($buyer)->post(route('facility.procurement.send', $po));
        $approval = Approval::where('approvable_id', $po->id)->firstOrFail();

        $this->fresh();
        $this->actingAs($pm)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'approved']);
        $approval->refresh();
        $this->assertSame('pending', $approval->status);
        $this->assertCount(1, $approval->steps);
        $this->assertSame('draft', $po->fresh()->status);
        // The PM can't approve twice
        $this->assertFalse(\App\Support\ApprovalChain::canDecide($pm, $approval));

        $this->fresh();
        $this->actingAs($this->owner)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'approved']);
        $this->assertSame('approved', $approval->fresh()->status);
        $this->assertSame('sent', $po->fresh()->status);
    }

    public function test_rejection_leaves_the_document_untouched(): void
    {
        $buyer = $this->member($this->role('Buyer', ['procurement.edit'], 'all', ['purchase_order' => 0]));
        $po = $this->draftPo(1000);
        $this->actingAs($buyer)->post(route('facility.procurement.send', $po));
        $approval = Approval::where('approvable_id', $po->id)->firstOrFail();

        $this->fresh();
        $this->actingAs($this->owner)->post(route('facility.approval-requests.decide', $approval), ['decision' => 'rejected', 'notes' => 'غالي']);
        $this->assertSame('rejected', $approval->fresh()->status);
        $this->assertSame('draft', $po->fresh()->status);
    }

    public function test_no_limit_set_means_no_approval_needed(): void
    {
        $buyer = $this->member($this->role('Buyer', ['procurement.edit']));
        $po = $this->draftPo(1000000);
        $this->actingAs($buyer)->post(route('facility.procurement.send', $po));
        $this->assertSame('sent', $po->fresh()->status);
        $this->assertSame(0, Approval::count());
    }

    public function test_owner_saves_role_controls(): void
    {
        $role = $this->role('Engineer', ['procurement.edit']);
        $this->actingAs($this->owner)->put(route('facility.roles.controls', $role), [
            'project_scope' => 'assigned',
            'limits' => ['purchase_order' => '25000', 'supplier_payment' => ''],
        ])->assertRedirect();
        $this->assertSame('assigned', $role->fresh()->project_scope);
        $this->assertEquals(25000, (float) ApprovalLimit::where('role_id', $role->id)->where('document_type', 'purchase_order')->value('max_amount'));
        $this->assertFalse(ApprovalLimit::where('role_id', $role->id)->where('document_type', 'supplier_payment')->exists());

        $this->get(route('facility.roles.index'))->assertOk();
        $this->get(route('facility.approval-requests.index'))->assertOk();
    }
}

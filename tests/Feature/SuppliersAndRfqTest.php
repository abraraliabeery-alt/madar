<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierRfq;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The company's supplier register, requests for quotation, the comparison and awarding a purchase order. */
class SuppliersAndRfqTest extends TestCase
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

    private function supplier(User $user, string $name): Supplier
    {
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['name' => $name, 'phone' => '0500000000'])->assertSessionHasNoErrors();

        return Supplier::where('facility_id', $user->facilities()->first()->id)->where('name', $name)->firstOrFail();
    }

    private function rfq(User $user): SupplierRfq
    {
        $this->actingAs($user)->post(route('facility.rfqs.store'), [
            'title' => 'توريد حديد وخرسانة',
            'items' => [['description' => 'حديد 16مم', 'unit' => 'طن', 'quantity' => 10], ['description' => 'خرسانة', 'unit' => 'م3', 'quantity' => 100]],
        ])->assertSessionHasNoErrors();

        return SupplierRfq::where('facility_id', $user->facilities()->first()->id)->latest('id')->firstOrFail();
    }

    public function test_supplier_register_validates_saudi_tax_and_bank_numbers(): void
    {
        $user = $this->contractor();
        $this->actingAs($user)->get(route('facility.suppliers.index'))->assertOk();
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['name' => 'x', 'vat_number' => '123'])->assertSessionHasErrors('vat_number');
        $this->actingAs($user)->post(route('facility.suppliers.store'), ['name' => 'x', 'iban' => 'GB00'])->assertSessionHasErrors('iban');
        $this->actingAs($user)->post(route('facility.suppliers.store'), [
            'name' => 'مؤسسة الحديد', 'vat_number' => '300000000000003', 'iban' => 'sa03 8000 0000 6080 1016 7519',
        ])->assertSessionHasNoErrors();
        $s = Supplier::sole();
        $this->assertSame('SA0380000000608010167519', $s->iban);
        $this->actingAs($user)->get(route('facility.suppliers.index'))->assertSee('مؤسسة الحديد');
    }

    public function test_a_purchase_order_can_use_a_register_supplier_and_used_suppliers_are_deactivated_not_deleted(): void
    {
        $user = $this->contractor();
        $s = $this->supplier($user, 'مورد الأسمنت');
        $this->actingAs($user)->post(route('facility.procurement.store'), [
            'title' => 'أسمنت', 'supplier_id' => $s->id, 'items' => [['description' => 'أسمنت', 'quantity' => 10, 'unit_price' => 20]],
        ])->assertSessionHasNoErrors();
        $po = PurchaseOrder::sole();
        $this->assertSame($s->id, $po->supplier_id);
        $this->assertSame('مورد الأسمنت', $po->supplier_name);
        $this->assertSame('مورد الأسمنت', $po->supplier_display_name);

        $this->actingAs($user)->delete(route('facility.suppliers.destroy', $s))->assertRedirect();
        $this->assertFalse($s->fresh()->is_active);
        $unused = $this->supplier($user, 'غير مستخدم');
        $this->actingAs($user)->delete(route('facility.suppliers.destroy', $unused));
        $this->assertNull(Supplier::find($unused->id));
    }

    public function test_quotes_are_compared_and_the_award_makes_a_draft_purchase_order(): void
    {
        $user = $this->contractor();
        $a = $this->supplier($user, 'المورد أ');
        $b = $this->supplier($user, 'المورد ب');
        $rfq = $this->rfq($user);
        [$steel, $concrete] = $rfq->items->all();

        // every line must be priced
        $this->actingAs($user)->post(route('facility.rfqs.quotes.store', $rfq), ['supplier_id' => $a->id, 'prices' => [$steel->id => 3000]])->assertSessionHasErrors('prices');
        $this->actingAs($user)->post(route('facility.rfqs.quotes.store', $rfq), ['supplier_id' => $a->id, 'tax_rate' => 15, 'prices' => [$steel->id => 3000, $concrete->id => 250]])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('facility.rfqs.quotes.store', $rfq), ['supplier_id' => $b->id, 'tax_rate' => 15, 'prices' => [$steel->id => 2900, $concrete->id => 270]])->assertSessionHasNoErrors();
        // re-entering a supplier's quote replaces it
        $this->actingAs($user)->post(route('facility.rfqs.quotes.store', $rfq), ['supplier_id' => $a->id, 'tax_rate' => 15, 'prices' => [$steel->id => 3000, $concrete->id => 240]])->assertSessionHasNoErrors();
        $this->assertSame(2, $rfq->quotes()->count());

        $res = $this->actingAs($user)->get(route('facility.rfqs.show', $rfq))->assertOk();
        $qa = $rfq->quotes()->where('supplier_id', $a->id)->first();
        $qb = $rfq->quotes()->where('supplier_id', $b->id)->first();
        $this->assertEquals(54000, $qa->subtotal);           // 30,000 + 24,000
        $this->assertEquals(62100, $qa->total);
        $this->assertEquals(56000, $qb->subtotal);           // 29,000 + 27,000
        $this->assertSame($qa->id, $res->viewData('bestQuoteId'));
        $this->assertEquals(2900, $res->viewData('bestLine')[$steel->id]);

        $this->actingAs($user)->post(route('facility.rfqs.award', $rfq), ['quote_id' => $qa->id])->assertRedirect();
        $rfq->refresh();
        $this->assertSame('awarded', $rfq->status);
        $po = PurchaseOrder::findOrFail($rfq->purchase_order_id);
        $this->assertSame('draft', $po->status);
        $this->assertSame($a->id, $po->supplier_id);
        $this->assertEquals(54000, (float) $po->subtotal);
        $this->assertEquals(62100, (float) $po->total);
        $this->assertSame(2, $po->items()->count());

        // closed: no second award, no new quotes
        $this->actingAs($user)->post(route('facility.rfqs.award', $rfq), ['quote_id' => $qb->id])->assertSessionHasErrors('quote_id');
        $this->actingAs($user)->post(route('facility.rfqs.quotes.store', $rfq), ['supplier_id' => $b->id, 'prices' => [$steel->id => 1, $concrete->id => 1]])->assertSessionHasErrors('supplier_id');
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_companies_are_isolated(): void
    {
        $mine = $this->contractor();
        $other = $this->contractor();
        $theirSupplier = $this->supplier($other, 'مورد غيري');
        $theirRfq = $this->rfq($other);
        $myRfq = $this->rfq($mine);

        $this->actingAs($mine)->get(route('facility.suppliers.index'))->assertDontSee('مورد غيري');
        $this->actingAs($mine)->put(route('facility.suppliers.update', $theirSupplier), ['name' => 'x'])->assertNotFound();
        $this->actingAs($mine)->delete(route('facility.suppliers.destroy', $theirSupplier))->assertNotFound();
        $this->actingAs($mine)->get(route('facility.rfqs.show', $theirRfq))->assertNotFound();
        $this->actingAs($mine)->post(route('facility.rfqs.award', $theirRfq), ['quote_id' => 1])->assertNotFound();
        // another company's supplier can't quote on my request or be put on my order
        $this->actingAs($mine)->post(route('facility.rfqs.quotes.store', $myRfq), [
            'supplier_id' => $theirSupplier->id, 'prices' => $myRfq->items->mapWithKeys(fn ($i) => [$i->id => 1])->all(),
        ])->assertSessionHasErrors('supplier_id');
        $this->actingAs($mine)->post(route('facility.procurement.store'), [
            'title' => 'x', 'supplier_id' => $theirSupplier->id, 'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 1]],
        ])->assertSessionHasErrors('supplier_id');
        $this->assertSame('مورد غيري', $theirSupplier->fresh()->name);
    }

    public function test_view_only_members_can_compare_but_not_award(): void
    {
        $owner = $this->contractor();
        $viewer = $this->member($owner, ['procurement.view']);
        $rfq = $this->rfq($owner);
        $this->actingAs($viewer)->get(route('facility.rfqs.show', $rfq))->assertOk();
        $this->actingAs($viewer)->get(route('facility.suppliers.index'))->assertOk();
        // the gate turns them away (redirect with a message for pages, 403 for JSON); nothing changes
        $this->actingAs($viewer)->postJson(route('facility.suppliers.store'), ['name' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->post(route('facility.suppliers.store'), ['name' => 'x'])->assertRedirect();
        $this->actingAs($viewer)->postJson(route('facility.rfqs.award', $rfq), ['quote_id' => 1])->assertForbidden();
        $this->assertSame(0, Supplier::count());
        $this->assertSame('open', $rfq->fresh()->status);
    }

    public function test_existing_typed_suppliers_are_moved_into_the_register(): void
    {
        $user = $this->contractor();
        $f = $user->facilities()->first()->id;
        // an order from before the register (typed name, no supplier_id)
        DB::table('purchase_orders')->insert(['facility_id' => $f, 'supplier_name' => 'مورد قديم', 'supplier_phone' => '0555', 'reference' => 'PO-OLD', 'status' => 'draft', 'subtotal' => 0, 'tax_rate' => 15, 'tax_amount' => 0, 'total' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $migration = require base_path('database/migrations/2026_12_11_000008_create_suppliers_and_supplier_rfqs_tables.php');
        $migration->backfillSuppliers();
        $migration->backfillSuppliers();   // running it again changes nothing
        $this->assertSame(1, Supplier::where('facility_id', $f)->count());
        $po = PurchaseOrder::where('reference', 'PO-OLD')->sole();
        $this->assertNotNull($po->supplier_id);
        $this->assertSame('مورد قديم', Supplier::find($po->supplier_id)->name);
        $this->assertSame('مورد قديم', $po->supplier_name);
    }
}

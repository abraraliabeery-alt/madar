<?php

namespace Tests\Feature;

use App\Models\BusinessActivity;
use App\Models\Client;
use App\Models\ExternalWorkOrder;
use App\Models\ProductionRecipe;
use App\Models\ProjectCostEntry;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientRegistryAndManufacturingTest extends TestCase
{
    use RefreshDatabase;

    private function factoryOwner(): User
    {
        $user = $this->makeFacilityUser();
        $user->facilities()->first()->activities()->attach(BusinessActivity::where('code', 'manufacturing')->value('id'));
        FacilityAccess::ensureCatalog();

        return $user;
    }

    public function test_a_client_is_registered_and_documents_link_to_it(): void
    {
        $user = $this->factoryOwner();
        $facility = $user->facilities()->first();
        $client = Client::create(['facility_id' => $facility->id, 'name' => 'شركة الاختبار', 'phone' => '0501']);

        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'title' => 'أبواب', 'client_id' => $client->id, 'priority' => 'normal',
            'items' => [['description' => 'باب', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $order = WorkOrder::first();
        $this->assertSame($client->id, $order->client_id);
        $this->assertSame('شركة الاختبار', $order->client_name);

        $this->actingAs($user)->get(route('facility.clients.show', $client))->assertOk()->assertSee('شركة الاختبار')->assertSee($order->number);
    }

    public function test_a_bare_client_name_registers_the_client_automatically(): void
    {
        $user = $this->factoryOwner();
        $facility = $user->facilities()->first();

        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'title' => 'أبواب', 'client_name' => 'عميل جديد', 'priority' => 'normal',
            'items' => [['description' => 'باب', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $client = Client::where('facility_id', $facility->id)->where('name', 'عميل جديد')->first();
        $this->assertNotNull($client);
        $this->assertSame($client->id, WorkOrder::first()->client_id);
    }

    private function project(\App\Models\Facility $facility, User $user): \App\Models\Product
    {
        $cityId = DB::table('cities')->insertGetId([
            'name' => 'Test City ' . uniqid(), 'slug' => 'test-city-' . uniqid(),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product = new \App\Models\Product();
        $product->forceFill(['facility_id' => $facility->id, 'owner_user_id' => $user->id, 'city_id' => $cityId, 'is_active' => true]);
        $product->save();

        return $product;
    }

    public function test_signing_a_contract_turns_the_counterparty_into_a_client(): void
    {
        $user = $this->factoryOwner();
        $facility = $user->facilities()->first();
        $product = $this->project($facility, $user);

        $this->actingAs($user)->post(route('facility.contracts.store'), [
            'product_id' => $product->id,
            'contract_type' => 'execution',
            'client_name' => 'جهة حكومية',
            'start_date' => now()->toDateString(),
            'total_amount' => 1000,
        ])->assertSessionHasNoErrors();

        $contract = \App\Models\Contract::first();
        $this->assertNotNull($contract->client_id);
        $this->assertSame('جهة حكومية', $contract->client_name);
        $this->assertSame($contract->client_id, Client::where('facility_id', $facility->id)->where('name', 'جهة حكومية')->value('id'));
    }

    public function test_recipe_issue_pulls_bom_materials_and_costs_the_project(): void
    {
        $user = $this->factoryOwner();
        $facility = $user->facilities()->first();
        $project = $this->project($facility, $user);

        // stock the material at a known price so the issue is valued
        \App\Models\InventoryMovement::create([
            'facility_id' => $facility->id, 'description' => 'ألمنيوم', 'unit' => 'كجم',
            'quantity' => 100, 'unit_cost' => 10, 'type' => 'in', 'reason' => 'purchase', 'created_by' => $user->id,
        ]);

        $recipe = ProductionRecipe::create(['facility_id' => $facility->id, 'name' => 'باب']);
        $recipe->items()->create(['description' => 'ألمنيوم', 'unit' => 'كجم', 'quantity' => 2, 'sort' => 0]);

        $this->actingAs($user)->post(route('facility.workorders.store'), [
            'title' => 'أبواب', 'priority' => 'normal',
            'items' => [['description' => 'باب', 'quantity' => 3, 'recipe_id' => $recipe->id]],
        ])->assertSessionHasNoErrors();

        $order = WorkOrder::first();
        $order->update(['product_id' => $project->id]);
        $order->items()->first()->update(['recipe_id' => $recipe->id]);
        $order->update(['status' => 'in_production']);

        $this->actingAs($user)->post(route('facility.workorders.issue-recipe', [$order, $order->items()->first()]), [
            'units' => 3,
        ])->assertSessionHasNoErrors();

        // 3 units × 2kg = 6kg issued at 10 → 60 project materials cost
        $movement = \App\Models\InventoryMovement::where('work_order_id', $order->id)->where('type', 'out')->first();
        $this->assertNotNull($movement);
        $this->assertEquals(6.0, (float) $movement->quantity);

        $cost = ProjectCostEntry::where('product_id', $project->id)->where('cost_type', 'materials')->first();
        $this->assertNotNull($cost);
        $this->assertEquals(60.0, (float) $cost->amount);
    }

    public function test_an_external_order_flows_between_two_companies(): void
    {
        $contractor = $this->factoryOwner();
        $requesterFacility = $contractor->facilities()->first();
        $factory = $this->factoryOwner();
        $partnerFacility = $factory->facilities()->first();

        $this->actingAs($contractor)->post(route('facility.external-orders.store'), [
            'partner_facility_id' => $partnerFacility->id,
            'title' => 'أبواب', 'agreed_total' => 500,
            'items' => [['description' => 'باب', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();

        $order = ExternalWorkOrder::first();
        $this->assertSame('sent', $order->status);

        // the partner cannot advance before accepting (422 rule renders as back-with-error)
        $this->actingAs($factory)->post(route('facility.external-orders.advance', $order))->assertSessionHas('error');
        $this->assertSame('sent', $order->fresh()->status);
        $this->actingAs($factory)->post(route('facility.external-orders.respond', $order), ['decision' => 'accept'])->assertRedirect();
        $this->assertSame('accepted', $order->fresh()->status);

        $this->actingAs($factory)->post(route('facility.external-orders.advance', $order));
        $this->actingAs($factory)->post(route('facility.external-orders.advance', $order));
        $this->assertSame('ready', $order->fresh()->status);

        $this->actingAs($contractor)->post(route('facility.external-orders.receive', $order));
        $this->assertSame('delivered', $order->fresh()->status);

        // the requester cannot see into the partner's other orders
        $this->actingAs($contractor)->get(route('facility.external-orders.show', $order))->assertOk();
        $this->actingAs($this->factoryOwner())->get(route('facility.external-orders.show', $order))->assertNotFound();
    }
}

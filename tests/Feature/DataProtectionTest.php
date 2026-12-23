<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Financial records survive deletions, a phone has one account, and a company sees only its own records. */
class DataProtectionTest extends TestCase
{
    use DatabaseTransactions;

    private function company(): array
    {
        $owner = $this->makeFacilityUser();

        $facility = $owner->facilities()->first();
        $facility->forceFill(['owner_user_id' => $owner->id])->save();

        return [$owner, $facility];
    }

    private function contract(Facility $facility, User $author): Contract
    {
        $product = $this->makeActiveProduct();
        $product->forceFill(['facility_id' => $facility->id])->save();
        $contract = (new Contract())->forceFill(['facility_id' => $facility->id, 'created_by' => $author->id, 'contract_type' => 'rent', 'contract_number' => 'C-' . uniqid(),
            'product_id' => $product->id, 'owner_id' => $product->owner_user_id, 'user_id' => $this->makeUser('client')->id, 'total_amount' => 1000, 'status' => 'active']);
        $contract->save();

        return $contract;
    }

    private function invoice(Contract $contract, User $author): Invoice
    {
        $invoice = (new Invoice())->forceFill(['contract_id' => $contract->id, 'facility_id' => $contract->facility_id, 'created_by' => $author->id, 'invoice_number' => 'I-' . uniqid(),
            'invoice_type' => 'rent', 'amount' => 1000, 'remaining_amount' => 1000, 'status' => 'sent', 'due_date' => now()->addMonth()]);
        $invoice->save();

        return $invoice;
    }

    public function test_deleting_a_person_contract_or_company_with_invoices_is_refused(): void
    {
        [$owner, $facility] = $this->company();
        $employee = $this->makeUser('client');
        $contract = $this->contract($facility, $owner);
        $invoice = $this->invoice($contract, $employee);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->from('/admin/users')->delete(route('admin.users.destroy', $employee))->assertRedirect('/admin/users')->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.contracts.destroy', $contract))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.facilities.destroy', $facility))->assertSessionHas('error');

        foreach ([$employee, $contract, $facility, $invoice] as $record) {
            $this->assertNotNull($record->fresh());
        }
    }

    public function test_the_database_itself_refuses_too(): void
    {
        [$owner, $facility] = $this->company();
        $employee = $this->makeUser('client');
        $this->invoice($this->contract($facility, $owner), $employee);
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $employee->id)->delete();
    }

    public function test_records_without_history_can_still_be_deleted(): void
    {
        $admin = $this->makeUser('admin');
        [$owner, $facility] = $this->company();
        $contract = $this->contract($facility, $owner);
        $person = $this->makeUser('client');

        $this->actingAs($admin)->delete(route('admin.contracts.destroy', $contract))->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('admin.users.destroy', $person))->assertSessionHas('success');
        $this->assertNull($contract->fresh());
        $this->assertNull($person->fresh());
        DB::table('accounting_entries')->where('facility_id', $facility->id)->delete();
        $this->actingAs($admin)->delete(route('admin.facilities.destroy', $facility))->assertSessionHas('success');
        $this->assertNull($facility->fresh());
    }

    public function test_company_removes_an_employee_but_their_records_stay(): void
    {
        [$owner, $facility] = $this->company();
        $employee = $this->makeUser('client');
        $facility->users()->attach($employee->id);
        $invoice = $this->invoice($this->contract($facility, $owner), $employee);

        $this->actingAs($owner)->delete(route('facility.users.destroy', $employee))->assertSessionHas('success');
        $this->assertFalse($facility->users()->where('users.id', $employee->id)->exists());
        $this->assertNotNull($employee->fresh());
        $this->assertNotNull($invoice->fresh());
    }

    public function test_one_account_per_phone_in_any_spelling(): void
    {
        $this->makeUser('client', ['phone_number' => '+966555777111']);
        $other = $this->makeUser('client', ['phone_number' => '+966555777222']);
        foreach (['0555777111', '966555777111', '+966555777111'] as $spelling) {
            try {
                $other->update(['phone_number' => $spelling]);
                $this->fail("$spelling was accepted twice");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('phone_number', $e->errors());
            }
            $other->refresh();
        }
        $other->update(['name' => 'اسم جديد']);
        $this->assertSame('+966555777222', $other->fresh()->phone_number);
    }

    public function test_no_page_opens_a_record_of_another_company(): void
    {
        [$owner, $facility] = $this->company();
        [$stranger] = $this->company();
        $client = Client::create(['facility_id' => $facility->id, 'name' => 'عميل خاص ' . uniqid()]);

        $this->assertNotContains($this->actingAs($owner)->get(route('facility.clients.show', $client))->status(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->get(route('facility.clients.show', $client))->status(), [403, 404]);
        $this->assertFalse(\App\Support\CompanyIsolation::allows($stranger, $client));
        $this->assertTrue(\App\Support\CompanyIsolation::allows($owner, $client));
    }

    public function test_api_shows_only_own_contracts_and_reports(): void
    {
        [$owner, $facility] = $this->company();
        [$stranger] = $this->company();
        $customer = $this->makeUser('client');
        $visitor = $this->makeUser('client');
        $contract = $this->contract($facility, $owner);
        $contract->forceFill(['user_id' => $customer->id])->saveQuietly();

        foreach ([$visitor, $stranger] as $user) {
            $this->actingAs($user, 'sanctum')->getJson("/api/v1/contracts/{$contract->id}")->assertForbidden();
            $this->getJson("/api/v1/financial/contracts?facility_id={$facility->id}")->assertForbidden();
            $this->assertStringNotContainsString($contract->contract_number, $this->getJson('/api/v1/contracts')->assertOk()->getContent());
        }
        $this->actingAs($visitor, 'sanctum')->getJson('/api/v1/contracts?user_id=' . $customer->id)->assertOk()->assertDontSee($contract->contract_number);
        $this->deleteJson("/api/v1/facility/legacy-contracts/{$contract->id}")->assertForbidden();

        $this->actingAs($customer, 'sanctum')->getJson("/api/v1/contracts/{$contract->id}")->assertOk();
        $this->getJson('/api/v1/contracts')->assertOk()->assertSee($contract->contract_number);
        $this->actingAs($owner, 'sanctum')->getJson("/api/v1/contracts/{$contract->id}")->assertOk();
        $this->getJson('/api/v1/contracts')->assertOk()->assertSee($contract->contract_number);
    }

    public function test_api_booking_belongs_to_its_customer(): void
    {
        [, $facility] = $this->company();
        $customer = $this->makeUser('client');
        $booking = Booking::create(['product_id' => $this->makeActiveProduct()->id, 'facility_id' => $facility->id, 'user_id' => $customer->id, 'name' => 'x', 'status' => 'pending']);
        $this->actingAs($this->makeUser('client'), 'sanctum')->deleteJson("/api/v1/bookings/{$booking->id}")->assertForbidden();
        $this->actingAs($customer, 'sanctum')->getJson("/api/v1/bookings/{$booking->id}")->assertOk();
    }

    public function test_saving_a_company_as_favorite_never_joins_it(): void
    {
        [, $facility] = $this->company();
        [$other] = $this->company();
        foreach ([$this->makeUser('client'), $other] as $user) {
            $this->actingAs($user, 'sanctum')->postJson("/api/v1/favorites/facilities/{$facility->id}")->assertOk();
            $this->assertFalse($user->facilities()->where('facilities.id', $facility->id)->exists());
            $this->assertTrue($user->favoriteFacilities()->where('facilities.id', $facility->id)->exists());
            // rows left by the old behaviour give no access either
            $facility->users()->attach($user->id);
            $this->assertNotContains($facility->id, \App\Support\CompanyIsolation::companyIds($user));
        }
    }
}

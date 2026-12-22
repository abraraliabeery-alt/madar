<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractorPostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_backdated_posting_income_statement_and_period_close(): void
    {
        $user = $this->makeFacilityUser();
        $this->actingAs($user);
        $facility = $user->facilities()->firstOrFail();
        $day = today()->subMonthNoOverflow()->startOfMonth();
        $owner = ['facility_id' => $facility->id, 'created_by' => $user->id];
        $period = AccountingPeriod::create($owner + [
            'period_name' => 'Prior month', 'period_type' => 'monthly',
            'start_date' => $day, 'end_date' => $day->copy()->endOfMonth(),
        ]);
        $account = fn ($type, $category, $side) => ChartOfAccount::create($owner + [
            'account_code' => $type, 'account_type' => $type, 'account_category' => $category,
            'normal_balance' => $side, 'account_name_en' => $type, 'account_name_ar' => $type,
        ]);
        $cash = $account('asset', 'current_asset', 'debit');
        $sales = $account('revenue', 'operating_revenue', 'credit');
        $cost = $account('expense', 'operating_expense', 'debit');
        $post = fn ($debit, $credit, $amount) => $this->post('/facility/accounting/entries', [
            'period_id' => $period->id, 'entry_date' => $day->toDateString(), 'description' => 'Test posting',
            'debit_account_id' => $debit->id, 'credit_account_id' => $credit->id, 'amount' => $amount,
        ]);
        $post($cash, $sales, 1000)->assertSessionHas('success');
        $post($cost, $cash, 200)->assertSessionHas('success');
        $this->assertEquals(800, $cash->fresh()->current_balance);
        $this->assertEquals(4, AccountingEntry::whereDate('entry_date', $day)->where('period_id', $period->id)->count());
        $this->get('/facility/accounting/reports/income-statement?period_id='.$period->id)
            ->assertOk()->assertViewHas('netIncome', fn ($net) => $net == 800)->assertSeeText('800.00 ر.س');

        // Exercise rollback after the debit and its balance update have succeeded.
        AccountingEntry::creating(function ($entry) {
            if ($entry->entry_type === 'credit' && $entry->amount == 17) {
                throw new \RuntimeException('Simulated credit failure');
            }
        });
        $post($cash, $sales, 17)->assertSessionHas('error');
        $this->assertEquals(800, $cash->fresh()->current_balance);
        $this->assertEquals(4, AccountingEntry::where('period_id', $period->id)->count());

        $this->post("/facility/accounting/periods/{$period->id}/close")->assertRedirect();
        $this->assertSame('closed', $period->fresh()->status);
        $post($cash, $sales, 10)->assertSessionHas('error');
        $this->assertEquals(4, AccountingEntry::where('period_id', $period->id)->count());
        $this->expectException(\DomainException::class);
        AccountingEntry::create($owner + [
            'entry_date' => $day, 'entry_type' => 'credit', 'account_type' => 'revenue',
            'amount' => 10, 'description' => 'Automatic posting',
        ]);
    }

    public function test_client_booking_uses_the_products_facility_preference(): void
    {
        $client = $this->makeUser('client');
        $product = $this->makeActiveProduct();
        foreach ([false, true] as $autoConfirm) {
            $product->facility->update(['auto_approve_bookings' => $autoConfirm]);
            $this->actingAs($client)->post('/client/bookings', [
                'product_id' => $product->id, 'total_amount' => 500,
            ])->assertSessionHas('success');
            $confirmation = $this->actingAs($client)->post(route('public.bookings.store'), [
                'product_id' => $product->id, 'name' => 'QA', 'email' => 'qa@example.test',
                'phone' => '0500000000', 'preferred_date' => today()->addDay()->toDateString(),
                'preferred_time' => '11:00', 'visit_type' => 'inspection',
            ])->assertSessionHas('success');
            $this->get($confirmation->headers->get('Location'))->assertOk()
                ->assertSeeText($autoConfirm ? 'موعد مؤكد' : 'في انتظار التأكيد');
            $this->assertDatabaseHas('bookings', [
                'product_id' => $product->id, 'visit_type' => 'inspection',
                'is_confirmed' => $autoConfirm, 'status' => $autoConfirm ? 'confirmed' : 'pending',
            ]);
            $this->assertDatabaseHas('bookings', [
                'product_id' => $product->id, 'facility_id' => $product->facility_id,
                'is_confirmed' => $autoConfirm, 'status' => $autoConfirm ? 'confirmed' : 'reserved',
            ]);
        }
    }
}

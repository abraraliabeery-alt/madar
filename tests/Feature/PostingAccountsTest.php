<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountingControlsService;
use App\Support\PostingAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** دليل الحسابات لكل شركة، وربط حسابات الترحيل الآلي لكل شركة. */
class PostingAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function company(): array
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->firstOrFail();
        $facility->update(['owner_user_id' => $user->id]);
        if (!ChartOfAccount::where('facility_id', $facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($facility->id, $user->id);
        }

        return [$user, $facility];
    }

    private function account(Facility $f, string $code, string $type = 'liability', string $normal = 'credit'): ChartOfAccount
    {
        return ChartOfAccount::create([
            'facility_id' => $f->id, 'account_code' => $code, 'account_name_ar' => 'حساب ' . $code, 'account_name_en' => 'Account ' . $code,
            'account_type' => $type, 'account_category' => $type === 'asset' ? 'current_asset' : 'current_liability',
            'normal_balance' => $normal, 'level' => 2, 'is_active' => true, 'opening_balance' => 0, 'current_balance' => 0, 'created_by' => $f->owner_user_id,
        ]);
    }

    private function issueInvoice(Facility $f, User $u): Invoice
    {
        $inv = Invoice::create([
            'facility_id' => $f->id, 'created_by' => $u->id, 'invoice_type' => 'sale', 'amount' => 1000, 'tax_amount' => 150,
            'tax_rate' => 0.15, 'net_amount' => 1150, 'remaining_amount' => 1150, 'status' => 'draft', 'due_date' => now()->addMonth(),
        ]);
        $inv->update(['status' => 'sent']);

        return $inv;
    }

    // ================================================================= item 4: chart of accounts screen

    public function test_account_code_is_unique_per_company_not_globally(): void
    {
        [$a] = $this->company();
        [$b] = $this->company();
        $payload = ['account_code' => '1170', 'account_name_ar' => 'صندوق فرعي', 'account_name_en' => 'Petty cash', 'account_type' => 'asset', 'account_category' => 'current_asset', 'normal_balance' => 'debit'];

        $this->actingAs($a)->post(route('facility.accounting.chart-of-accounts.store'), $payload)->assertSessionHasNoErrors();
        // the same code in another company is fine
        $this->actingAs($b)->post(route('facility.accounting.chart-of-accounts.store'), $payload)->assertSessionHasNoErrors();
        // but not twice in one company
        $this->actingAs($a)->post(route('facility.accounting.chart-of-accounts.store'), $payload)->assertSessionHasErrors('account_code');
        $this->assertSame(2, ChartOfAccount::where('account_code', '1170')->count());
    }

    public function test_parent_must_belong_to_the_same_company(): void
    {
        [$a, $fa] = $this->company();
        [, $fb] = $this->company();
        $foreignParent = ChartOfAccount::where('facility_id', $fb->id)->where('account_code', '1000')->firstOrFail();
        $payload = ['account_code' => '1171', 'account_name_ar' => 'x', 'account_name_en' => 'x', 'account_type' => 'asset', 'account_category' => 'current_asset', 'normal_balance' => 'debit', 'parent_account_id' => $foreignParent->id];

        $this->actingAs($a)->post(route('facility.accounting.chart-of-accounts.store'), $payload)->assertSessionHasErrors('parent_account_id');
    }

    public function test_system_and_posting_accounts_keep_code_type_and_side(): void
    {
        [$u, $f] = $this->company();
        $this->actingAs($u);
        $vat = ChartOfAccount::where('facility_id', $f->id)->where('account_code', '2110')->firstOrFail();
        $base = ['account_name_ar' => 'ضريبة', 'account_name_en' => 'VAT', 'account_type' => 'liability', 'account_category' => 'current_liability', 'normal_balance' => 'credit'];

        $this->put(route('facility.accounting.chart-of-accounts.update', $vat), $base + ['account_code' => '2119'])->assertSessionHasErrors('account_code');
        $this->assertSame('2110', $vat->fresh()->account_code);
        // renaming is fine
        $this->put(route('facility.accounting.chart-of-accounts.update', $vat), ['account_code' => '2110', 'account_name_ar' => 'ضريبة المخرجات'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('ضريبة المخرجات', $vat->fresh()->account_name_ar);

        // a user account mapped for posting is protected too
        $own = $this->account($f, '2116');
        PostingAccounts::set($f->id, 'vat_output', $own->id);
        $this->put(route('facility.accounting.chart-of-accounts.update', $own), ['account_code' => '2117', 'account_name_ar' => 'x', 'account_name_en' => 'x', 'account_type' => 'liability', 'account_category' => 'current_liability', 'normal_balance' => 'credit'])
            ->assertSessionHasErrors('account_code');
    }

    // ================================================================= item 5: posting account map

    public function test_default_postings_are_unchanged_without_a_mapping(): void
    {
        [$u, $f] = $this->company();
        $this->actingAs($u);
        $inv = $this->issueInvoice($f, $u);
        $vat = AccountingEntry::where('reference_type', 'invoice')->where('reference_id', $inv->id)->where('amount', 150)->firstOrFail();
        $this->assertSame('2110', $vat->account->account_code);
    }

    public function test_remapping_sends_postings_to_the_new_account_and_only_for_that_company(): void
    {
        [$ua, $fa] = $this->company();
        [$ub, $fb] = $this->company();
        $custom = $this->account($fa, '2115');

        $this->actingAs($ua)->put(route('facility.accounting.posting-accounts.update'), ['map' => ['vat_output' => $custom->id]])->assertSessionHasNoErrors();
        $this->assertSame($custom->id, ChartOfAccount::forCode($fa->id, '2110')->id);

        $inv = $this->issueInvoice($fa, $ua);
        $vat = AccountingEntry::where('reference_type', 'invoice')->where('reference_id', $inv->id)->where('amount', 150)->firstOrFail();
        $this->assertSame($custom->id, $vat->account_id);

        // company B still posts to its own 2110
        $this->actingAs($ub);
        $invB = $this->issueInvoice($fb, $ub);
        $vatB = AccountingEntry::where('reference_type', 'invoice')->where('reference_id', $invB->id)->where('amount', 150)->firstOrFail();
        $this->assertSame('2110', $vatB->account->account_code);
        $this->assertSame($fb->id, (int) $vatB->account->facility_id);

        // ensure() for a mapped purpose returns the mapped account and does not recreate the default
        $this->assertSame($custom->id, ChartOfAccount::ensure($fa->id, '2110', 'x', 'x', 'liability', 'current_liability', 'credit')->id);

        // B can't map to A's account
        $this->actingAs($ub)->put(route('facility.accounting.posting-accounts.update'), ['map' => ['vat_output' => $custom->id]])->assertSessionHasErrors('map.vat_output');
    }

    public function test_mapping_rejects_wrong_account_type_and_can_be_cleared(): void
    {
        [$u, $f] = $this->company();
        $this->actingAs($u);
        $asset = $this->account($f, '1175', 'asset', 'debit');
        $this->put(route('facility.accounting.posting-accounts.update'), ['map' => ['vat_output' => $asset->id]])->assertSessionHasErrors('map.vat_output');
        $this->assertSame([], PostingAccounts::mapFor($f->id));

        $liab = $this->account($f, '2118');
        $this->put(route('facility.accounting.posting-accounts.update'), ['map' => ['vat_output' => $liab->id]]);
        $this->assertNotEmpty(PostingAccounts::mapFor($f->id));
        $this->put(route('facility.accounting.posting-accounts.update'), ['map' => ['vat_output' => '']]);
        $this->assertSame([], PostingAccounts::mapFor($f->id));
        $this->get(route('facility.accounting.posting-accounts.index'))->assertOk()->assertSee('ربط الحسابات')->assertSee('ضريبة القيمة المضافة');
    }

    public function test_cash_and_bank_list_replaces_the_code_pattern(): void
    {
        [$u, $f] = $this->company();
        $this->actingAs($u);
        $svc = app(AccountingControlsService::class);
        $this->assertContains('1100', $svc->cashAccounts($f->id)->pluck('account_code')->all());

        $wallet = $this->account($f, '1450', 'asset', 'debit');
        $bank = ChartOfAccount::where('facility_id', $f->id)->where('account_code', '1200')->firstOrFail();
        $this->put(route('facility.accounting.posting-accounts.update'), ['cash_mode' => 'list', 'cash_accounts' => [$wallet->id, $bank->id]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['1200', '1450'], $svc->cashAccounts($f->id)->pluck('account_code')->all());
        $this->assertTrue(\App\Services\CashFlowStatementService::isCash($wallet));

        $this->put(route('facility.accounting.posting-accounts.update'), ['cash_mode' => 'pattern'])->assertSessionHasNoErrors();
        $this->assertContains('1100', $svc->cashAccounts($f->id)->pluck('account_code')->all());
    }
}

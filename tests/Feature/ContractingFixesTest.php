<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\Contract;
use App\Models\ExecutionBid;
use App\Models\ExecutionRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Services\FinancialStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContractingFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeContract(): array
    {
        $product = $this->makeActiveProduct();
        $client = $this->makeUser('client');

        $contract = new Contract();
        $contract->forceFill([
            'contract_type' => 'rent',
            'owner_id' => $product->owner_user_id,
            'product_id' => $product->id,
            'user_id' => $client->id,
            'facility_id' => $product->facility_id,
            'status' => 'active',
            'total_amount' => 12000,
        ]);
        $contract->save();

        return [$contract, $client, $product];
    }

    // 1.1 — صاحب المنشأة يصل لفاتورته (كانت ترجع 403 لغياب InvoicePolicy)
    public function test_facility_can_view_own_invoice(): void
    {
        [$contract, , $product] = $this->makeContract();
        $facilityUser = \App\Models\User::find($product->owner_user_id);

        $invoice = new Invoice();
        $invoice->forceFill([
            'contract_id' => $contract->id,
            'facility_id' => $contract->facility_id,
            'created_by' => $facilityUser->id,
            'invoice_number' => 'INV-' . uniqid(),
            'invoice_type' => 'sale',
            'amount' => 1000,
            'remaining_amount' => 1000,
            'status' => 'sent',
            'due_date' => now()->addMonth(),
        ]);
        $invoice->save();

        $this->actingAs($facilityUser)
            ->get(route('facility.invoices.show', $invoice))
            ->assertOk();
    }

    // 1.2 — صفحة عقد بدون عرض لا تنهار (offer_id فارغ)
    public function test_contract_show_works_without_offer(): void
    {
        [$contract, , $product] = $this->makeContract();
        $facilityUser = \App\Models\User::find($product->owner_user_id);

        $this->actingAs($facilityUser)
            ->get(route('facility.contracts.show', $contract))
            ->assertOk();
    }

    // 3.1 — ميزانية دنيا أكبر من قصوى ترفض
    public function test_execution_request_rejects_inverted_budget(): void
    {
        $facilityUser = $this->makeFacilityUser();

        $this->actingAs($facilityUser)->post(route('facility.execution-requests.store'), [
            'budget_min' => 500000,
            'budget_max' => 100000,
            'due_date' => now()->addMonth()->toDateString(),
            'translations' => [
                ['locale' => 'ar', 'title' => 'طلب اختبار', 'description' => 'وصف'],
            ],
        ])->assertSessionHasErrors(['budget_max']);
    }

    // 3.1 — تاريخ مستهدف في الماضي يرفض
    public function test_execution_request_rejects_past_due_date(): void
    {
        $facilityUser = $this->makeFacilityUser();

        $this->actingAs($facilityUser)->post(route('facility.execution-requests.store'), [
            'budget_min' => 100000,
            'budget_max' => 500000,
            'due_date' => '2020-01-01',
            'translations' => [
                ['locale' => 'ar', 'title' => 'طلب اختبار', 'description' => 'وصف'],
            ],
        ])->assertSessionHasErrors(['due_date']);
    }

    // 2.1 — فاتورة المورد ودفعتها لا تحسب ضمن الذمم المدينة/المحصل
    public function test_purchase_invoice_and_payment_excluded_from_receivables(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();

        // فاتورة مبيعات (AR) + دفعة محصلة
        $arInvoice = Invoice::create([
            'facility_id' => $facility->id,
            'created_by' => $facilityUser->id,
            'invoice_number' => 'AR-' . uniqid(),
            'invoice_type' => 'sale',
            'amount' => 10000,
            'remaining_amount' => 10000,
            'net_amount' => 10000,
            'status' => 'sent',
            'due_date' => now()->addMonth(),
        ]);
        Payment::create([
            'facility_id' => $facility->id,
            'invoice_id' => $arInvoice->id,
            'created_by' => $facilityUser->id,
            'payment_method' => 'cash',
            'amount' => 4000,
            'payment_date' => now()->toDateString(),
            'status' => 'confirmed',
        ]);

        // فاتورة مورد (AP) + دفعة مسددة
        $apInvoice = Invoice::create([
            'facility_id' => $facility->id,
            'created_by' => $facilityUser->id,
            'invoice_number' => 'VINV-' . uniqid(),
            'invoice_type' => 'purchase',
            'amount' => 5000,
            'remaining_amount' => 5000,
            'net_amount' => 5000,
            'status' => 'sent',
            'due_date' => now()->addMonth(),
        ]);
        Payment::create([
            'facility_id' => $facility->id,
            'invoice_id' => $apInvoice->id,
            'created_by' => $facilityUser->id,
            'payment_method' => 'cash',
            'amount' => 5000,
            'payment_date' => now()->toDateString(),
            'status' => 'confirmed',
        ]);

        $summary = FinancialStatsService::summary($facility);

        $this->assertEquals(10000.0, $summary['invoiced']);
        $this->assertEquals(5000.0, $summary['billed_to_vendors']);
        $this->assertEquals(4000.0, $summary['collected']);
        $this->assertEquals(5000.0, $summary['paid_to_vendors']);
        // الذمم المدينة لا تشمل فاتورة المورد
        $this->assertCount(1, FinancialStatsService::arInvoices($facility)->get());
        $this->assertCount(1, FinancialStatsService::apInvoices($facility)->get());
    }

    // 2.2 + 2.4 — مستخلص بضريبة: المتبقي = الصافي شامل الضريبة
    public function test_progress_claim_invoice_remaining_includes_tax(): void
    {
        [$contract, , $product] = $this->makeContract();
        $facilityUser = \App\Models\User::find($product->owner_user_id);

        $this->actingAs($facilityUser)->post(route('facility.invoices.store'), [
            'contract_id' => $contract->id,
            'invoice_type' => 'progress_claim',
            'invoice_number' => 'MST-' . uniqid(),
            'amount' => 10000,
            'tax_rate' => 0.15,
            'due_date' => now()->addMonth()->toDateString(),
        ])->assertRedirect();

        $invoice = Invoice::where('invoice_type', 'progress_claim')->latest()->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(1500.0, (float) $invoice->tax_amount);
        $this->assertEquals(11500.0, (float) $invoice->net_amount);
        $this->assertEquals(11500.0, (float) $invoice->remaining_amount);
    }

    public function test_project_reconciles_contracts_purchases_variation_and_partial_collection(): void
    {
        [$contract, $client, $project] = $this->makeContract();
        $owner = \App\Models\User::findOrFail($project->owner_user_id);
        $this->actingAs($owner);
        $second = $contract->replicate(['contract_number']);
        $second->total_amount = 3000;
        $second->save();

        $scope = ['facility_id' => $project->facility_id, 'product_id' => $project->id];
        foreach (['sent', 'sent', 'draft'] as $status) {
            PurchaseOrder::create($scope + ['reference' => uniqid('PO-'), 'status' => $status,
                'subtotal' => 1000, 'tax_amount' => 150, 'total' => 1150]);
        }
        $url = route('facility.projects.commercial', $project);
        $this->post($url.'/variations', ['title' => 'Additional work'])->assertSessionHasNoErrors();
        $variation = $project->variationOrders()->sole();
        $this->post($url.'/boq', ['description' => 'Additional work', 'unit' => 'ls',
            'quantity' => 1, 'unit_rate' => 600, 'variation_order_id' => $variation->id])->assertSessionHasNoErrors();
        $this->post($url.'/variations/'.$variation->id.'/decide', ['decision' => 'approved'])->assertRedirect();
        $this->assertEquals(600, $variation->fresh()->amount);
        $this->post($url.'/boq', ['description' => 'Late addition', 'unit' => 'ls',
            'quantity' => 1, 'unit_rate' => 90, 'variation_order_id' => $variation->id])->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseMissing('boq_items', ['product_id' => $project->id, 'unit_rate' => 90]);
        $item = $variation->items()->sole();
        $this->post($url.'/certificates', ['contract_id' => $contract->id, 'retention_rate' => 0,
            'qty' => [$item->id => 1]])->assertSessionHasNoErrors();
        $certificate = $project->paymentCertificates()->sole();
        $this->post($url.'/certificates/'.$certificate->id.'/approve')->assertRedirect();
        $invoice = $certificate->fresh()->invoice;
        $this->assertEquals(600, $invoice->amount);
        $this->actingAs($client)->postJson(route('client.contracts.pay-invoice', $contract), [
            'invoice_id' => $invoice->id, 'payment_method' => 'bank_transfer', 'amount' => 200,
            'payment_date' => today()->toDateString(),
        ])->assertOk()->assertJson(['success' => true]);
        $payment = Payment::where('invoice_id', $invoice->id)->sole();
        $this->actingAs($owner)->post(route('facility.financial.confirm-payment', $payment))->assertOk();

        $this->post(route('facility.financial.confirm-payment', $payment))->assertOk();
        $this->assertEquals(200, $invoice->fresh()->paid_amount);
        $this->assertEquals(490, $invoice->fresh()->remaining_amount);
        $this->assertEquals(2, AccountingEntry::where('reference_type', 'payment')->where('reference_id', $payment->id)->count());

        $report = $this->get(route('facility.projects.report'))->assertOk();
        $row = $report->viewData('profitability')->sole();
        $this->assertEquals(15600, $row->signed_amount + $row->approved_changes);
        $this->assertEquals(2000, $row->spend);
        $projectPage = $this->get(route('facility.projects.show', $project))->assertOk();
        $figures = $projectPage->viewData('profitability');
        $this->assertEquals(15600, $figures['contract_value']);
        $this->assertEquals(13600, $figures['profit']);
        $this->assertEquals(200, $figures['collected']);
        $this->assertEquals($invoice->net_amount - 200, $figures['outstanding']);
    }

    private function makeProductIn(\App\Models\Facility $facility, int $ownerId): Product
    {
        $cityId = DB::table('cities')->insertGetId([
            'name' => 'Test City ' . uniqid(),
            'slug' => 'test-city-' . uniqid(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = new Product();
        $product->forceFill([
            'facility_id' => $facility->id,
            'owner_user_id' => $ownerId,
            'city_id' => $cityId,
            'is_active' => true,
            'is_verified' => true,
        ]);
        $product->save();

        return $product;
    }

    // قبول أمر شراء بمورد وبدون عقد ينشئ فاتورة مورد وقيودا متوازنة
    public function test_po_accept_creates_vendor_invoice_and_balanced_entries(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();
        $supplier = $this->makeFacilityUser()->facilities()->first();

        $po = PurchaseOrder::create([
            'facility_id' => $facility->id,
            'supplier_facility_id' => $supplier->id,
            'reference' => 'PO-T' . uniqid(),
            'status' => 'sent',
            'subtotal' => 2000,
            'tax_rate' => 15,
            'tax_amount' => 300,
            'total' => 2300,
            'due_date' => now()->addMonth(),
        ]);
        $po->items()->create([
            'description' => 'مواد بناء',
            'unit' => 'حبة',
            'quantity' => 10,
            'unit_price' => 200,
            'total' => 2000,
        ]);

        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $this->actingAs($facilityUser)
            ->post(route('facility.procurement.accept', $po))
            ->assertRedirect();

        $this->assertEquals('invoiced', $po->fresh()->status);

        $invoice = Invoice::where('invoice_number', 'VINV-' . $po->reference)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals('purchase', $invoice->invoice_type);
        $this->assertEquals(2300.0, (float) $invoice->net_amount);

        $entries = AccountingEntry::where('reference_type', 'invoice')
            ->where('reference_id', $invoice->id)
            ->get();
        $this->assertEquals(2300.0, (float) $entries->where('entry_type', 'debit')->sum('amount'));
        $this->assertEquals(2300.0, (float) $entries->where('entry_type', 'credit')->sum('amount'));
    }

    // حفظ عقد بالحقول الإجبارية فقط ينجح ويملأ الافتراضيات
    public function test_contract_store_with_required_fields_only(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();
        $product = $this->makeProductIn($facility, $facilityUser->id);
        $client = $this->makeUser('client');

        $this->actingAs($facilityUser)->post(route('facility.contracts.store'), [
            'product_id' => $product->id,
            'contract_type' => 'execution',
            'start_date' => now()->toDateString(),
            'total_amount' => 50000,
            'user_id' => $client->id,
            'owner_id' => $facilityUser->id,
            'terms_conditions_ar' => 'شروط العقد بالعربية',
        ])->assertRedirect();

        $contract = Contract::latest()->first();
        $this->assertNotNull($contract);
        $this->assertEquals(0.0, (float) $contract->late_fee_rate);
        $this->assertEquals(0.0, (float) $contract->early_payment_discount);
        $this->assertEquals('draft', $contract->status);
        $this->assertEquals('شروط العقد بالعربية', $contract->translations->firstWhere('locale', 'ar')?->content);
    }

    // حفظ عقد مع عرض مقبول يحفظ الربط بالعرض
    public function test_contract_store_links_accepted_bid(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();
        $product = $this->makeProductIn($facility, $facilityUser->id);
        $client = $this->makeUser('client');
        $supplierUser = $this->makeFacilityUser();
        $supplier = $supplierUser->facilities()->first();

        $execRequest = new ExecutionRequest();
        $execRequest->forceFill([
            'facility_id' => $facility->id,
            'product_id' => $product->id,
            'type' => 'contracting',
            'status' => 'awarded',
            'priority' => 'medium',
            'budget_min' => 10000,
            'budget_max' => 50000,
            'due_date' => now()->addMonth(),
        ]);
        $execRequest->save();

        $bid = new ExecutionBid();
        $bid->forceFill([
            'execution_request_id' => $execRequest->id,
            'executor_facility_id' => $supplier->id,
            'executor_user_id' => $supplierUser->id,
            'price_total' => 45000,
            'status' => 'accepted',
        ]);
        $bid->save();

        $this->actingAs($facilityUser)->post(route('facility.contracts.store'), [
            'product_id' => $product->id,
            'contract_type' => 'execution',
            'start_date' => now()->toDateString(),
            'total_amount' => 45000,
            'user_id' => $client->id,
            'owner_id' => $facilityUser->id,
            'accepted_bid_id' => $bid->id,
        ])->assertRedirect();

        $contract = Contract::latest()->first();
        $this->assertEquals($bid->id, $contract->execution_bid_id);
    }

    // عقد تنفيذ: بادئة EXE- + نوع مترجم + شروط عربية محفوظة + العرض المقبول يظهر
    public function test_execution_contract_prefix_labels_terms_and_bid(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();
        $product = $this->makeProductIn($facility, $facilityUser->id);
        $client = $this->makeUser('client');
        $supplierUser = $this->makeFacilityUser();
        $supplier = $supplierUser->facilities()->first();

        $execRequest = new ExecutionRequest();
        $execRequest->forceFill([
            'facility_id' => $facility->id,
            'product_id' => $product->id,
            'type' => 'contracting',
            'status' => 'awarded',
            'priority' => 'medium',
            'budget_min' => 10000,
            'budget_max' => 50000,
            'due_date' => now()->addMonth(),
        ]);
        $execRequest->save();

        $bid = new ExecutionBid();
        $bid->forceFill([
            'execution_request_id' => $execRequest->id,
            'executor_facility_id' => $supplier->id,
            'executor_user_id' => $supplierUser->id,
            'price_total' => 45000,
            'status' => 'accepted',
        ]);
        $bid->save();

        $this->actingAs($facilityUser)->post(route('facility.contracts.store'), [
            'product_id' => $product->id,
            'contract_type' => 'execution',
            'start_date' => now()->toDateString(),
            'total_amount' => 45000,
            'user_id' => $client->id,
            'owner_id' => $facilityUser->id,
            'accepted_bid_id' => $bid->id,
            'terms_conditions_ar' => 'الشروط العربية للعقد',
        ])->assertRedirect();

        $contract = Contract::latest()->first();
        $this->assertStringStartsWith('EXE-', $contract->contract_number);
        $this->assertEquals($bid->id, $contract->execution_bid_id);
        $this->assertEquals('الشروط العربية للعقد', $contract->terms_conditions_ar);

        // القائمة تعرض النوع مترجما
        $this->actingAs($facilityUser)
            ->get(route('facility.contracts.index'))
            ->assertSee('عقد تنفيذ');

        // صفحة العقد تعرض النوع والحالة مترجمين + العرض المقبول
        $this->actingAs($facilityUser)
            ->get(route('facility.contracts.show', $contract))
            ->assertSee('عقد تنفيذ')
            ->assertSee('مسودة')
            ->assertSee('الشروط العربية للعقد')
            ->assertSee($supplier->name)
            ->assertSee('45,000.00');

        // صفحة التعديل تعرض الشروط المحفوظة
        $this->actingAs($facilityUser)
            ->get(route('facility.contracts.edit', $contract))
            ->assertSee('الشروط العربية للعقد');
    }

    // إرسال أمر شراء بدون مورد يرجع برسالة خطأ ولا يغير الحالة
    public function test_po_send_without_supplier_returns_error(): void
    {
        $facilityUser = $this->makeFacilityUser();
        $facility = $facilityUser->facilities()->first();

        $po = PurchaseOrder::create([
            'facility_id' => $facility->id,
            'supplier_facility_id' => null,
            'reference' => 'PO-T' . uniqid(),
            'status' => 'draft',
            'subtotal' => 1000,
            'tax_rate' => 15,
            'tax_amount' => 150,
            'total' => 1150,
            'due_date' => now()->addMonth(),
        ]);
        $po->items()->create([
            'description' => 'بند',
            'unit' => 'حبة',
            'quantity' => 1,
            'unit_price' => 1000,
            'total' => 1000,
        ]);

        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $this->actingAs($facilityUser)
            ->post(route('facility.procurement.send', $po))
            ->assertSessionHasErrors();

        $this->assertEquals('draft', $po->fresh()->status);
    }
}

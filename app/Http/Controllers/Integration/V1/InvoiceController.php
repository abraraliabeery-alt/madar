<?php

namespace App\Http\Controllers\Integration\V1;

use App\Http\Resources\Integration\InvoiceResource;
use App\Models\Contract;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    /** Invoice types an integration may create; contracting/certificate invoices come from their own workflows. */
    public const CREATABLE_TYPES = ['rent', 'sale', 'deposit', 'commission', 'refund', 'variation'];

    public function index(Request $request)
    {
        $this->validateInput($request, [
            'status' => 'nullable|in:draft,sent,paid,overdue,cancelled',
            'type' => 'nullable|string|max:30',
            'contract_id' => 'nullable|integer',
        ]);

        // Receivables only: supplier (purchase) invoices are not part of this resource
        $query = $this->scoped($request, Invoice::class)->where('invoice_type', '!=', 'purchase');

        return $this->listResponse($request, $query, InvoiceResource::class, function ($q) use ($request) {
            $q->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
              ->when($request->filled('type'), fn ($q) => $q->where('invoice_type', $request->input('type')))
              ->when($request->filled('contract_id'), fn ($q) => $q->where('contract_id', (int) $request->input('contract_id')));
        });
    }

    public function show(Request $request, $id)
    {
        $invoice = $this->scoped($request, Invoice::class)->where('invoice_type', '!=', 'purchase')->whereKey((int) $id)->first();

        return $invoice ? $this->one($invoice, InvoiceResource::class) : $this->notFound();
    }

    /**
     * Create an invoice. Same arithmetic as the web form: VAT on (amount − discount),
     * zero for non-standard categories; total = amount + VAT + late fee − discount.
     * Starts as a draft unless "issue": true (issuing posts it to the ledger).
     */
    public function store(Request $request)
    {
        $facilityId = $this->facilityId($request);
        $data = $this->validateInput($request, [
            'contract_id' => ['nullable', 'integer', Rule::exists('contracts', 'id')->where('facility_id', $facilityId)],
            'type' => ['required', Rule::in(self::CREATABLE_TYPES)],
            'amount' => 'required|numeric|min:0.01|max:9999999999',
            'due_date' => 'required|date',
            'discount_amount' => 'nullable|numeric|min:0',
            'late_fee_amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:1',
            'tax_category' => 'nullable|in:standard,zero_rated,export,exempt,out_of_scope',
            'kind' => 'nullable|in:standard,simplified',
            'buyer_name' => 'nullable|required_if:kind,standard|required_with:buyer_vat_number|string|max:255',
            'buyer_vat_number' => ['nullable', 'string', new \App\Rules\SaudiVatNumber()],
            'buyer_cr_number' => 'nullable|string|max:20',
            'buyer_address' => 'nullable|string|max:500',
            'installment_number' => 'nullable|integer|min:1',
            'payment_terms_days' => 'nullable|integer|min:1',
            'notes' => 'nullable|string|max:5000',
            'issue' => 'nullable|boolean',
        ]);

        $discount = (float) ($data['discount_amount'] ?? 0);
        if ($discount > (float) $data['amount']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['discount_amount' => [__('The discount cannot exceed the amount.')]]);
        }
        $category = $data['tax_category'] ?? 'standard';
        $rate = $category === 'standard' ? (float) ($data['tax_rate'] ?? 0) : 0.0;
        $tax = round(max(0, (float) $data['amount'] - $discount) * $rate, 2);
        $lateFee = (float) ($data['late_fee_amount'] ?? 0);
        $net = round((float) $data['amount'] + $tax + $lateFee - $discount, 2);

        $invoice = DB::transaction(function () use ($data, $facilityId, $request, $discount, $category, $rate, $tax, $lateFee, $net) {
            $invoice = Invoice::create(array_filter([
                'facility_id' => $facilityId,
                'created_by' => $this->key($request)->created_by,
                'contract_id' => $data['contract_id'] ?? null,
                'invoice_type' => $data['type'],
                'invoice_kind' => Invoice::resolveKind($data['kind'] ?? null, $data['buyer_vat_number'] ?? null),
                'amount' => $data['amount'],
                'discount_amount' => $discount,
                'late_fee_amount' => $lateFee,
                'tax_category' => $category,
                'tax_rate' => $rate,
                'tax_amount' => $tax,
                'net_amount' => $net,
                'remaining_amount' => $net,
                'due_date' => $data['due_date'],
                'buyer_name' => $data['buyer_name'] ?? null,
                'buyer_vat_number' => $data['buyer_vat_number'] ?? null,
                'buyer_cr_number' => $data['buyer_cr_number'] ?? null,
                'buyer_address' => $data['buyer_address'] ?? null,
                'installment_number' => $data['installment_number'] ?? null,
                'payment_terms_days' => $data['payment_terms_days'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], fn ($v) => $v !== null));

            if (!empty($data['issue'])) {
                // draft → sent: the model posts revenue/receivable/VAT on this transition
                $invoice->update(['status' => 'sent']);
            }

            return $invoice;
        });

        return $this->one($invoice->fresh(), InvoiceResource::class, 201);
    }
}

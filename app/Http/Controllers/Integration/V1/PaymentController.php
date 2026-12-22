<?php

namespace App\Http\Controllers\Integration\V1;

use App\Http\Resources\Integration\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $this->validateInput($request, [
            'invoice_id' => 'nullable|integer',
            'contract_id' => 'nullable|integer',
            'status' => 'nullable|in:pending,confirmed,failed,refunded',
        ]);

        return $this->listResponse($request, $this->scoped($request, Payment::class), PaymentResource::class, function ($q) use ($request) {
            $q->when($request->filled('invoice_id'), fn ($q) => $q->where('invoice_id', (int) $request->input('invoice_id')))
              ->when($request->filled('contract_id'), fn ($q) => $q->where('contract_id', (int) $request->input('contract_id')))
              ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
        });
    }

    public function show(Request $request, $id)
    {
        $payment = $this->scoped($request, Payment::class)->whereKey((int) $id)->first();

        return $payment ? $this->one($payment, PaymentResource::class) : $this->notFound();
    }

    /**
     * Record a receipt, with the web form's rules: the invoice/contract must be the company's,
     * the invoice issued and not cancelled, and the amount no more than what is still owed.
     * "received": true (default) confirms it at once (invoice settled, entries posted, voucher).
     */
    public function store(Request $request)
    {
        $facilityId = $this->facilityId($request);
        $data = $this->validateInput($request, [
            'invoice_id' => ['nullable', 'integer', Rule::exists('invoices', 'id')->where('facility_id', $facilityId)->whereNull('deleted_at')],
            'contract_id' => ['nullable', 'integer', Rule::exists('contracts', 'id')->where('facility_id', $facilityId)],
            'method' => 'required|in:cash,bank_transfer,credit_card,check,online',
            'amount' => 'required|numeric|min:0.01|max:9999999999',
            'payment_date' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'check_number' => 'nullable|string|max:255',
            'transaction_id' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'received' => 'nullable|boolean',
        ]);

        $payment = DB::transaction(function () use ($data, $facilityId, $request) {
            $contractId = $data['contract_id'] ?? null;
            if (!empty($data['invoice_id'])) {
                $invoice = Invoice::where('facility_id', $facilityId)->whereKey($data['invoice_id'])->lockForUpdate()->firstOrFail();
                if (in_array($invoice->status, ['draft', 'cancelled'], true) || $invoice->invoice_type === 'purchase') {
                    throw ValidationException::withMessages(['invoice_id' => [__('Payments can only be recorded on an issued, non-cancelled sales invoice.')]]);
                }
                if ((float) $data['amount'] - (float) $invoice->remaining_amount > 0.009) {
                    throw ValidationException::withMessages(['amount' => [__('The amount exceeds what is still owed on the invoice') . ' (' . number_format((float) $invoice->remaining_amount, 2, '.', '') . ').']]);
                }
                // The contract follows the invoice, as in the web form
                $contractId = $invoice->contract_id ?? $contractId;
            }

            $payment = Payment::create(array_filter([
                'facility_id' => $facilityId,
                'created_by' => $this->key($request)->created_by,
                'invoice_id' => $data['invoice_id'] ?? null,
                'contract_id' => $contractId,
                'payment_method' => $data['method'],
                'amount' => $data['amount'],
                'payment_date' => $data['payment_date'],
                'reference_number' => $data['reference_number'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'check_number' => $data['check_number'] ?? null,
                'transaction_id' => $data['transaction_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'pending',
            ], fn ($v) => $v !== null));

            if ($data['received'] ?? true) {
                $payment->confirm();
                $payment->updateContractPaymentStatus();
                $payment->createAccountingEntries();
            }

            return $payment;
        });

        return $this->one($payment->fresh(), PaymentResource::class, 201);
    }
}

<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Invoice;
use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FacilityPaymentController extends Controller
{
    /**
     * عرض قائمة المدفوعات
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $query = \App\Support\FacilityAccess::scopeByContract($facility->payments(), 'payments.contract_id')->with(['invoice', 'contract', 'contract.product']);

        // Receipts from clients vs payments to suppliers
        $purchase = \App\Services\FinancialStatsService::PURCHASE_TYPE;
        if ($request->input('direction') === 'in') {
            $query->where(fn ($q) => $q->whereDoesntHave('invoice')->orWhereHas('invoice', fn ($i) => $i->where('invoice_type', '!=', $purchase)));
        } elseif ($request->input('direction') === 'out') {
            $query->whereHas('invoice', fn ($i) => $i->where('invoice_type', $purchase));
        }

        // فلترة حسب الطريقة
        if ($request->filled('method')) {
            $query->where('payment_method', $request->method);
        }

        // فلترة حسب الحالة
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // البحث
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                  ->orWhere('payment_reference', 'like', "%{$search}%")
                  ->orWhereHas('invoice', function($q2) use ($search) {
                      $q2->where('invoice_number', 'like', "%{$search}%");
                  });
            });
        }

        $payments = $query->orderBy('created_at', 'desc')->paginate(15);

        return view('facility.payments.index', compact('payments', 'facility'));
    }

    /**
     * عرض نموذج إنشاء دفعة
     */
    public function create()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $invoices = $facility->invoices()
            ->whereIn('status', ['sent', 'overdue'])
            // Customer receipts only: supplier bills are paid from the purchase order
            ->where('invoice_type', '!=', \App\Services\FinancialStatsService::PURCHASE_TYPE)
            ->with(['contract', 'contract.product'])
            ->get();

        $contracts = $facility->contracts()
            ->where('status', 'active')
            ->with(['product', 'user'])
            ->get();

        $paymentMethods = [
            'cash' => __('نقدا'),
            'bank_transfer' => __('تحويل بنكي'),
            'credit_card' => __('بطاقة ائتمان'),
            'check' => __('شيك'),
            'online' => __('دفع إلكتروني'),
        ];

        return view('facility.payments.create', compact('invoices', 'contracts', 'paymentMethods'));
    }

    /**
     * حفظ دفعة جديدة
     */
    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'contract_id' => 'nullable|exists:contracts,id',
            'payment_method' => 'required|in:cash,bank_transfer,credit_card,check,online',
            'amount' => 'required|numeric|min:0',
            'payment_date' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'check_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'payment_reference' => 'nullable|string|max:255',
            'bank_reference' => 'nullable|string|max:255',
            'transaction_id' => 'nullable|string|max:255',
            'processing_fee' => 'nullable|numeric|min:0',
            'payment_gateway' => 'nullable|string|max:255',
            'installment_number' => 'nullable|integer|min:1',
            'late_fee_paid' => 'nullable|numeric|min:0',
            'discount_applied' => 'nullable|numeric|min:0',
        ]);

        if ($error = $this->checkTargets($request, $facility)) {
            return redirect()->back()->with('error', $error)->withInput();
        }

        DB::beginTransaction();
        try {
            $data = $request->only((new Payment)->getFillable());
            $data['facility_id'] = $facility->id;
            $data['created_by'] = Auth::id();
            $data['status'] = 'pending';
            // The contract follows the invoice, so a receipt always lands on the right project
            if (!empty($data['invoice_id'])) {
                $data['contract_id'] = Invoice::whereKey($data['invoice_id'])->value('contract_id') ?? ($data['contract_id'] ?? null);
            }

            $payment = Payment::create($data);

            // "Received now" (default) records and confirms in one step: invoice settled, entries posted,
            // receipt voucher issued. Unticked (e.g. a post-dated cheque) it waits as pending.
            if ($request->boolean('received_now', true)) {
                $payment->confirm();
                $payment->updateContractPaymentStatus();
                $payment->createAccountingEntries();
            }

            DB::commit();

            return redirect()->route('facility.payments.index')
                ->with('success', __('تم إنشاء الدفعة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', __('حدث خطأ أثناء إنشاء الدفعة: ') . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * The invoice/contract must belong to this company, and a receipt can't exceed what is
     * still owed on the invoice (an excess is recorded on its own, without an invoice, as an advance).
     */
    private function checkTargets(Request $request, $facility, ?Payment $existing = null): ?string
    {
        $invoice = null;
        if ($request->filled('invoice_id')) {
            $invoice = $facility->invoices()->whereKey($request->invoice_id)->first();
            if (!$invoice) {
                return __('الفاتورة المختارة لا تتبع منشأتك');
            }
            if (in_array($invoice->status, ['draft', 'cancelled'], true)) {
                return __('لا يمكن تسجيل دفعة على فاتورة مسودة أو ملغاة');
            }
        }
        if ($request->filled('contract_id') && !$facility->contracts()->whereKey($request->contract_id)->exists()) {
            return __('العقد المختار لا يتبع منشأتك');
        }
        if ($invoice) {
            $owed = round((float) $invoice->remaining_amount + ($existing && $existing->invoice_id == $invoice->id && $existing->rawStatus() === 'confirmed' ? (float) $existing->amount : 0), 2);
            if ((float) $request->amount - $owed > 0.009) {
                return __('المبلغ أكبر من المتبقي على الفاتورة') . ' (' . number_format($owed, 2) . '). '
                    . __('سجل الزيادة كدفعة مستقلة بدون فاتورة (دفعة مقدمة) حتى لا يختل رصيد العميل.');
            }
        }
        if ((float) $request->amount <= 0) {
            return __('المبلغ يجب أن يكون أكبر من صفر');
        }

        return null;
    }

    /**
     * عرض تفاصيل الدفعة
     */
    public function show(Payment $payment)
    {
        $this->authorize('view', $payment);
        
        $payment->load(['invoice', 'contract', 'contract.product', 'contract.user']);
        
        return view('facility.payments.show', compact('payment'));
    }

    /**
     * عرض نموذج تعديل الدفعة
     */
    public function edit(Payment $payment)
    {
        $this->authorize('update', $payment);
        
        $facility = Auth::user()->facilities()->first();
        // include the payment's current invoice/contract even if their status changed
        $invoices = $facility->invoices()
            ->where(function ($q) use ($payment) {
                $q->whereIn('status', ['sent', 'overdue'])
                  ->orWhere('invoices.id', $payment->invoice_id);
            })
            ->with(['contract', 'contract.product'])
            ->get();

        $contracts = $facility->contracts()
            ->where(function ($q) use ($payment) {
                $q->where('status', 'active')
                  ->orWhere('contracts.id', $payment->contract_id);
            })
            ->with(['product', 'user'])
            ->get();

        $paymentMethods = [
            'cash' => __('نقدا'),
            'bank_transfer' => __('تحويل بنكي'),
            'credit_card' => __('بطاقة ائتمان'),
            'check' => __('شيك'),
            'online' => __('دفع إلكتروني'),
        ];

        return view('facility.payments.edit', compact('payment', 'invoices', 'contracts', 'paymentMethods'));
    }

    /**
     * تحديث الدفعة
     */
    public function update(Request $request, Payment $payment)
    {
        $this->authorize('update', $payment);

        $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'contract_id' => 'nullable|exists:contracts,id',
            'payment_method' => 'required|in:cash,bank_transfer,credit_card,check,online',
            'amount' => 'required|numeric|min:0',
            'payment_date' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'check_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'payment_reference' => 'nullable|string|max:255',
            'bank_reference' => 'nullable|string|max:255',
            'transaction_id' => 'nullable|string|max:255',
            'processing_fee' => 'nullable|numeric|min:0',
            'payment_gateway' => 'nullable|string|max:255',
            'installment_number' => 'nullable|integer|min:1',
            'late_fee_paid' => 'nullable|numeric|min:0',
            'discount_applied' => 'nullable|numeric|min:0',
        ]);

        $facility = Auth::user()->facilities()->first();
        if ($error = $this->checkTargets($request, $facility, $payment)) {
            return redirect()->back()->with('error', $error)->withInput();
        }

        $data = $request->only((new Payment)->getFillable());
        unset($data['status'], $data['facility_id'], $data['created_by']);

        // A confirmed receipt is already in the ledger and on a voucher: only descriptive fields may change.
        // To correct the money, record it as bounced/refunded and enter it again.
        if ($payment->rawStatus() === 'confirmed') {
            $money = ['amount', 'invoice_id', 'contract_id', 'payment_method', 'payment_date', 'processing_fee', 'discount_applied', 'late_fee_paid'];
            foreach ($money as $field) {
                if (array_key_exists($field, $data) && (string) $data[$field] !== '' && $this->differs($payment, $field, $data[$field])) {
                    return redirect()->back()->withInput()->with('error', __('الدفعة مؤكدة ومقيدة. لتصحيح المبلغ أو التاريخ أو الفاتورة: سجلها كمرتجعة ثم أدخلها من جديد.'));
                }
                unset($data[$field]);
            }
        }

        DB::beginTransaction();
        try {
            $payment->update($data);

            DB::commit();

            return redirect()->route('facility.payments.index')
                ->with('success', __('تم تحديث الدفعة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', __('حدث خطأ أثناء تحديث الدفعة: ') . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * حذف الدفعة
     */
    public function destroy(Payment $payment)
    {
        $this->authorize('delete', $payment);

        if ($payment->rawStatus() === 'confirmed') {
            return redirect()->back()->with('error', __('الدفعة مؤكدة ومقيدة في الدفاتر ولا تحذف. استخدم "شيك مرتجع/رفض" أو "استرداد" ليعكس قيدها.'));
        }

        $payment->delete();

        return redirect()->route('facility.payments.index')
            ->with('success', __('تم حذف الدفعة بنجاح'));
    }

    /**
     * تأكيد الدفعة
     */
    public function confirm(Payment $payment)
    {
        $this->authorize('update', $payment);
        
        DB::beginTransaction();
        try {
            $payment->confirm();

            // تحديث حالة العقد
            $payment->updateContractPaymentStatus();

            // The money is in now: post it (once)
            $payment->createAccountingEntries();

            DB::commit();

            return redirect()->back()->with('success', __('تم تأكيد الدفعة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', __('حدث خطأ أثناء تأكيد الدفعة: ') . $e->getMessage());
        }
    }

    /**
     * إلغاء الدفعة
     */
    public function fail(Payment $payment)
    {
        $this->authorize('update', $payment);

        try {
            $wasConfirmed = $payment->rawStatus() === 'confirmed';
            $payment->fail();
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $wasConfirmed
            ? __('تم تسجيل الدفعة كمرتجعة: عكس قيدها وعاد المبلغ مستحقا على الفاتورة')
            : __('تم إلغاء الدفعة'));
    }

    private function differs(Payment $payment, string $field, $value): bool
    {
        $current = $payment->getAttributes()[$field] ?? null;
        if (in_array($field, ['amount', 'processing_fee', 'discount_applied', 'late_fee_paid'], true)) {
            return abs((float) $current - (float) $value) > 0.004;
        }
        if ($field === 'payment_date') {
            return \Carbon\Carbon::parse($current)->toDateString() !== \Carbon\Carbon::parse($value)->toDateString();
        }

        return (string) $current !== (string) $value;
    }

    /**
     * استرداد الدفعة
     */
    public function refund(Payment $payment)
    {
        $this->authorize('update', $payment);
        
        DB::beginTransaction();
        try {
            // refund() reverses the ledger lines itself
            $payment->refund();

            DB::commit();

            return redirect()->back()->with('success', __('تم استرداد الدفعة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', __('حدث خطأ أثناء استرداد الدفعة: ') . $e->getMessage());
        }
    }

    /**
     * إحصائيات المدفوعات
     */
    public function statistics()
    {
        $facility = Auth::user()->facilities()->first();
        
        $stats = [
            'total_payments' => $facility->payments()->count(),
            'confirmed_payments' => $facility->payments()->where('status', 'confirmed')->count(),
            'pending_payments' => $facility->payments()->where('status', 'pending')->count(),
            'failed_payments' => $facility->payments()->where('status', 'failed')->count(),
            'refunded_payments' => $facility->payments()->where('status', 'refunded')->count(),
            'total_amount' => $facility->payments()->where('status', 'confirmed')->sum('amount'),
            'total_processing_fees' => $facility->payments()->where('status', 'confirmed')->sum('processing_fee'),
        ];

        return view('facility.payments.statistics', compact('stats'));
    }

    /**
     * تصدير المدفوعات
     */
    public function export(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        $filters = $request->only(['method', 'status']);
        $filters['facility_id'] = $facility->id;
        
        $payments = \App\Support\FacilityAccess::scopeByContract($facility->payments(), 'payments.contract_id')
            ->with(['invoice', 'contract', 'contract.product'])
            ->when($request->method, function($q) use ($request) {
                $q->where('payment_method', $request->method);
            })
            ->when($request->status, function($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->get();

        // إنشاء ملف CSV
        $filename = 'payments_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function() use ($payments) {
            $file = fopen('php://output', 'w');
            
            // رؤوس الأعمدة
            fputcsv($file, [
                'Reference', 'Invoice Number', 'Contract Number', 'Product', 'Method', 
                'Amount', 'Status', 'Date', 'Created At'
            ]);

            // البيانات
            foreach ($payments as $payment) {
                fputcsv($file, [
                    $payment->reference_number,
                    $payment->invoice->invoice_number ?? '',
                    $payment->contract->contract_number ?? '',
                    $payment->contract->product->getTranslatedTitle() ?? '',
                    $payment->getPaymentMethodDisplayName(),
                    $payment->amount,
                    $payment->status,
                    $payment->payment_date->format('Y-m-d'),
                    $payment->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
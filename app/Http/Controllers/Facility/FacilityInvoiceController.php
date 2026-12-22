<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Contract;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FacilityInvoiceController extends Controller
{
    /**
     * عرض قائمة الفواتير
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $query = \App\Support\FacilityAccess::scopeByContract($facility->invoices(), 'invoices.contract_id')->with(['contract', 'contract.product', 'contract.user']);

        // فواتير الموردين (purchase) تدار في صفحة المشتريات — هذه الصفحة للذمم المدينة
        if ($request->get('type') !== 'purchase') {
            $query->where('invoice_type', '!=', 'purchase');
        }

        // فلترة حسب النوع
        if ($request->filled('type')) {
            $query->where('invoice_type', $request->type);
        }

        if ($request->query('due') === 'today') {
            $query->whereDate('due_date', today())->whereNotIn('status', ['draft', 'paid', 'cancelled']);
        }

        // فلترة حسب الحالة
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // البحث
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('contract', function($q2) use ($search) {
                      $q2->where('contract_number', 'like', "%{$search}%");
                  });
            });
        }

        $cfFields = \App\Support\CustomFields::fields('invoice', $facility->id);
        \App\Support\CustomFields::applyFilters($query, 'invoice', $cfFields, (array) $request->input('cff'));

        $invoices = $query->orderBy('created_at', 'desc')->paginate(15);
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('invoice', $invoices->pluck('id'), $facility->id);

        return view('facility.invoices.index', compact('invoices', 'cfFields', 'cfColumns', 'cfValues'));
    }

    /**
     * عرض نموذج إنشاء فاتورة
     */
    public function create()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $contracts = $facility->contracts()
            ->where('status', 'active')
            ->with(['product', 'user', 'offer'])
            ->get();

        $invoiceTypes = [
            'rent' => __('إيجار'),
            'sale' => __('بيع'),
            'deposit' => __('عربون'),
            'commission' => __('عمولة'),
            'refund' => __('استرداد'),
        ];

        return view('facility.invoices.create', compact('contracts', 'invoiceTypes'));
    }

    /**
     * ZATCA buyer details: a VAT number must be a valid Saudi TIN, and a standard
     * (B2B) tax invoice must name the buyer.
     */
    public static function buyerRules(): array
    {
        return [
            'invoice_kind' => 'nullable|in:standard,simplified',
            'buyer_name' => 'nullable|required_if:invoice_kind,standard|required_with:buyer_vat_number|string|max:255',
            'buyer_vat_number' => ['nullable', 'string', new \App\Rules\SaudiVatNumber()],
            'buyer_cr_number' => 'nullable|string|max:20',
            'buyer_address' => 'nullable|string|max:500',
        ];
    }

    /**
     * حفظ فاتورة جديدة
     */
    /** The invoice's own notes/payment-terms columns mirror the first translated row (the repeater posts rows). */
    private static function mergeTranslatedTexts(Request $request): void
    {
        if (!$request->has('translations')) {
            return;
        }
        $rows = collect($request->input('translations'));
        $request->merge(['notes' => $rows->pluck('notes')->filter()->first(), 'payment_terms' => $rows->pluck('payment_terms')->filter()->first()]);
    }

    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $request->validate(\App\Support\Translations::rules(['notes', 'payment_terms'], false) + [
            'contract_id' => 'required|exists:contracts,id',
            'invoice_type' => 'required|in:rent,sale,deposit,commission,refund,purchase,progress_claim,down_payment,retention,variation',
            'amount' => 'required|numeric|min:0',
            'due_date' => 'required|date',
            'payment_terms' => 'nullable|string',
            'notes' => 'nullable|string',
            'installment_number' => 'nullable|integer|min:1',
            'installment_amount' => 'nullable|numeric|min:0',
            'late_fee_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:1',
            'tax_category' => 'nullable|in:standard,zero_rated,export,exempt,out_of_scope',
            'payment_terms_days' => 'nullable|integer|min:1',
        ] + self::buyerRules());

        self::mergeTranslatedTexts($request);
        if (!$facility->contracts()->whereKey($request->contract_id)->exists()) {
            return redirect()->back()->withInput()->with('error', __('العقد المختار لا يتبع منشأتك'));
        }
        \App\Support\CustomFields::validate($request, 'invoice', $facility->id);

        DB::beginTransaction();
        try {
            $data = $request->only((new Invoice)->getFillable());
            // A new invoice starts as a draft: it posts when issued, never with an arbitrary status/paid amount
            unset($data['paid_amount'], $data['status']);
            // Empty optional fields arrive as null; the columns have defaults (0) and are NOT NULL
            $data = array_filter($data, fn ($v) => $v !== null);
            $data['facility_id'] = $facility->id;
            $data['created_by'] = Auth::id();
            $data['invoice_kind'] = Invoice::resolveKind($request->input('invoice_kind'), $request->input('buyer_vat_number'));

            // حساب الضريبة
            if ($request->tax_rate) {
                // VAT is charged on what the client actually pays for: the amount after discount
                $data['tax_amount'] = round(max(0, $request->amount - (float) $request->discount_amount) * $request->tax_rate, 2);
            }

            // Zero-rated, exempt (e.g. residential rent) and out-of-scope supplies carry no VAT
            if (!empty($data['tax_category']) && $data['tax_category'] !== 'standard') {
                $data['tax_amount'] = 0;
                $data['tax_rate'] = 0;
            }

            // حساب المبلغ الصافي
            $data['net_amount'] = $request->amount + ($data['tax_amount'] ?? 0) + ($request->late_fee_amount ?? 0) - ($request->discount_amount ?? 0);

            // المتبقي = الصافي شامل الضريبة − المدفوع (يبدأ بصفر)
            $data['remaining_amount'] = $data['net_amount'];

            $invoice = Invoice::create($data);
            \App\Support\Translations::sync($invoice, $request->input('translations'), ['notes', 'payment_terms'], [], false);

            // إنشاء الحسابات المزدوجة
            $invoice->createAccountingEntries();
            \App\Support\CustomFields::save($invoice, $request->input('cf'));

            DB::commit();

            return redirect()->route('facility.invoices.index')
                ->with('success', __('تم إنشاء الفاتورة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', __('حدث خطأ أثناء إنشاء الفاتورة: ') . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * عرض تفاصيل الفاتورة
     */
    public function show(Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        
        $invoice->load(['contract', 'contract.product', 'contract.user', 'payments']);

        // ZATCA phase-1 QR: generated once when the issued invoice is first displayed
        \App\Services\ZatcaService::ensureQr($invoice);

        return view('facility.invoices.show', compact('invoice'));
    }

    /**
     * عرض نموذج تعديل الفاتورة
     */
    public function edit(Invoice $invoice)
    {
        $this->authorize('update', $invoice);
        
        $facility = Auth::user()->facilities()->first();
        $contracts = $facility->contracts()
            ->where('status', 'active')
            ->with(['product', 'user', 'offer'])
            ->get();

        $invoiceTypes = [
            'rent' => __('إيجار'),
            'sale' => __('بيع'),
            'deposit' => __('عربون'),
            'commission' => __('عمولة'),
            'refund' => __('استرداد'),
        ];
        
        return view('facility.invoices.edit', compact('invoice', 'contracts', 'invoiceTypes'));
    }

    /**
     * تحديث الفاتورة
     */
    public function update(Request $request, Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        $request->validate(\App\Support\Translations::rules(['notes', 'payment_terms'], false) + [
            'contract_id' => 'required|exists:contracts,id',
            'invoice_type' => 'required|in:rent,sale,deposit,commission,refund,purchase,progress_claim,down_payment,retention,variation',
            'amount' => 'required|numeric|min:0',
            'due_date' => 'required|date',
            'payment_terms' => 'nullable|string',
            'notes' => 'nullable|string',
            'installment_number' => 'nullable|integer|min:1',
            'installment_amount' => 'nullable|numeric|min:0',
            'late_fee_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:1',
            'tax_category' => 'nullable|in:standard,zero_rated,export,exempt,out_of_scope',
            'payment_terms_days' => 'nullable|integer|min:1',
        ] + self::buyerRules());

        self::mergeTranslatedTexts($request);
        $facility = Auth::user()->facilities()->first();
        if (!$facility || !$facility->contracts()->whereKey($request->contract_id)->exists()) {
            return redirect()->back()->withInput()->with('error', __('العقد المختار لا يتبع منشأتك'));
        }

        \App\Support\CustomFields::validate($request, 'invoice', $invoice->facility_id);

        // An issued invoice is in the ledger and the VAT return: its money can't be edited in place.
        // Company-defined fields are descriptive, so they stay editable (they never touch amounts or entries).
        if ($invoice->status !== 'draft') {
            DB::transaction(function () use ($invoice, $request) {
                $invoice->update($request->only(['due_date', 'payment_terms', 'notes']));
                \App\Support\Translations::sync($invoice, $request->input('translations'), ['notes', 'payment_terms'], [], false);
                \App\Support\CustomFields::save($invoice, $request->input('cf'));
            });

            return redirect()->route('facility.invoices.show', $invoice)
                ->with('success', __('حدثت البيانات الوصفية فقط. الفاتورة مصدرة ومقيدة: لتصحيح المبلغ ألغها (إشعار دائن) وأصدر فاتورة جديدة.'));
        }

        DB::beginTransaction();
        try {
            $data = $request->only((new Invoice)->getFillable());
            unset($data['paid_amount'], $data['status'], $data['facility_id'], $data['created_by']);
            // Empty optional fields arrive as null; the columns have defaults (0) and are NOT NULL
            $data = array_filter($data, fn ($v) => $v !== null);
            // Buyer fields are nullable: clearing one in the form clears it on the draft
            foreach (['buyer_name', 'buyer_vat_number', 'buyer_cr_number', 'buyer_address'] as $f) {
                $data[$f] = $request->input($f) ?: null;
            }
            $data['invoice_kind'] = Invoice::resolveKind($request->input('invoice_kind'), $request->input('buyer_vat_number'));

            // حساب الضريبة
            if ($request->tax_rate) {
                // VAT is charged on what the client actually pays for: the amount after discount
                $data['tax_amount'] = round(max(0, $request->amount - (float) $request->discount_amount) * $request->tax_rate, 2);
            }

            // Zero-rated, exempt (e.g. residential rent) and out-of-scope supplies carry no VAT
            if (!empty($data['tax_category']) && $data['tax_category'] !== 'standard') {
                $data['tax_amount'] = 0;
                $data['tax_rate'] = 0;
            }

            // حساب المبلغ الصافي
            $data['net_amount'] = $request->amount + ($data['tax_amount'] ?? 0) + ($request->late_fee_amount ?? 0) - ($request->discount_amount ?? 0);

            $invoice->update($data);
            $invoice->calculateRemainingAmount()->save();
            \App\Support\CustomFields::save($invoice, $request->input('cf'));

            DB::commit();

            return redirect()->route('facility.invoices.index')
                ->with('success', __('تم تحديث الفاتورة بنجاح'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', __('حدث خطأ أثناء تحديث الفاتورة: ') . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * حذف الفاتورة
     */
    public function destroy(Invoice $invoice)
    {
        $this->authorize('delete', $invoice);

        if ($invoice->status !== 'draft') {
            return redirect()->back()->with('error', __('الفاتورة مصدرة ومقيدة في الدفاتر ولا تحذف. استخدم "إلغاء الفاتورة" ليصدر إشعار دائن يعكس قيدها.'));
        }

        $invoice->delete();

        return redirect()->route('facility.invoices.index')
            ->with('success', __('تم حذف الفاتورة بنجاح'));
    }

    /**
     * إلغاء فاتورة مصدرة بإشعار دائن (يعكس القيد بتاريخ اليوم).
     */
    public function cancel(Request $request, Invoice $invoice)
    {
        $this->authorize('update', $invoice);
        $request->validate(['reason' => 'nullable|string|max:255']);

        if ($invoice->status === 'draft') {
            $invoice->update(['status' => 'cancelled']);

            return redirect()->back()->with('success', __('ألغيت المسودة'));
        }

        try {
            $invoice->cancel($request->reason);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', __('ألغيت الفاتورة وصدر إشعار دائن عكس قيدها بتاريخ اليوم'));
    }

    /**
     * إصدار فاتورة مسودة (تتحول إلى "مرسلة" وتدخل في المستحقات والتدفق النقدي).
     */
    public function issue(Invoice $invoice)
    {
        $this->authorize('update', $invoice);
        abort_unless($invoice->status === 'draft', 422, __('الفاتورة ليست مسودة'));

        $invoice->update(['status' => 'sent']);

        return redirect()->back()->with('success', __('تم إصدار الفاتورة') . ' ' . $invoice->invoice_number);
    }

    /**
     * إصدار كل الفواتير المسودة المختارة دفعة وحدة.
     */
    public function issueBulk(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        abort_unless($facility, 404);

        $data = $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer',
        ]);

        $count = 0;
        $facility->invoices()
            ->whereIn('id', $data['invoice_ids'])
            ->where('status', 'draft')
            ->where('invoice_type', '!=', 'purchase')
            ->get()
            ->each(function ($invoice) use (&$count) { $invoice->update(['status' => 'sent']); $count++; });

        return redirect()->back()->with('success', __('تم إصدار') . ' ' . $count . ' ' . __('فاتورة'));
    }

    /**
     * إرسال تذكير دفع
     */
    public function sendReminder(Invoice $invoice)
    {
        $this->authorize('update', $invoice);
        
        if ($invoice->sendPaymentReminder()) {
            return redirect()->back()->with('success', __('تم إرسال التذكير بنجاح'));
        }

        return redirect()->back()->with('error', __('لا يمكن إرسال التذكير في الوقت الحالي'));
    }

    /**
     * إنشاء فواتير تلقائية للعقود
     */
    public function generateInvoices()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $contracts = $facility->contracts()
            ->where('status', 'active')
            ->where('next_payment_date', '<=', now()->toDateString())
            ->get();

        $generated = 0;
        foreach ($contracts as $contract) {
            $nextInstallment = $contract->getNextUnpaidInstallment();
            if ($nextInstallment) {
                Invoice::create([
                    'contract_id' => $contract->id,
                    'invoice_type' => $contract->contract_type,
                    'amount' => $nextInstallment['amount'],
                    'due_date' => $nextInstallment['due_date'],
                    'installment_number' => $nextInstallment['installment_number'],
                    'installment_amount' => $nextInstallment['amount'],
                    'facility_id' => $facility->id,
                    'created_by' => Auth::id(),
                    'remaining_amount' => $nextInstallment['amount'],
                ]);
                $generated++;
            }
        }

        return redirect()->route('facility.invoices.index')
            ->with('success', "تم إنشاء {$generated} فاتورة تلقائيا");
    }

    /**
     * إحصائيات الفواتير
     */
    public function statistics()
    {
        $facility = Auth::user()->facilities()->first();
        
        $stats = [
            'total_invoices' => $facility->invoices()->count(),
            'paid_invoices' => $facility->invoices()->where('status', 'paid')->count(),
            'pending_invoices' => $facility->invoices()->whereIn('status', ['draft', 'sent'])->count(),
            'overdue_invoices' => $facility->invoices()->where('status', 'overdue')->count(),
            'total_amount' => $facility->invoices()->sum('amount'),
            'paid_amount' => $facility->invoices()->sum('paid_amount'),
            'remaining_amount' => $facility->invoices()->sum('remaining_amount'),
        ];

        return view('facility.invoices.statistics', compact('stats'));
    }

    /**
     * تصدير الفواتير
     */
    public function export(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        $filters = $request->only(['type', 'status']);
        $filters['facility_id'] = $facility->id;
        
        $invoices = \App\Support\FacilityAccess::scopeByContract($facility->invoices(), 'invoices.contract_id')
            ->with(['contract', 'contract.product'])
            ->when($request->type, function($q) use ($request) {
                $q->where('invoice_type', $request->type);
            })
            ->when($request->status, function($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->get();

        // إنشاء ملف CSV
        $filename = 'invoices_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function() use ($invoices) {
            $file = fopen('php://output', 'w');
            
            // رؤوس الأعمدة
            fputcsv($file, [
                'Invoice Number', 'Contract Number', 'Product', 'Type', 'Amount', 
                'Paid Amount', 'Remaining', 'Status', 'Due Date', 'Created At'
            ]);

            // البيانات
            foreach ($invoices as $invoice) {
                fputcsv($file, [
                    $invoice->invoice_number,
                    $invoice->contract->contract_number ?? '',
                    $invoice->contract?->product?->getTranslatedTitle() ?? '',
                    $invoice->invoice_type,
                    $invoice->amount,
                    $invoice->paid_amount,
                    $invoice->remaining_amount,
                    $invoice->status,
                    $invoice->due_date->format('Y-m-d'),
                    $invoice->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
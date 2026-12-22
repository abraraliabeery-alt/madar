<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderTranslation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FacilityProcurementController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    public function index()
    {
        $facility = $this->facility();

        $cfFields = \App\Support\CustomFields::fields('purchase_order', $facility->id);
        $orders = \App\Support\CustomFields::applyFilters(
            \App\Support\FacilityAccess::scopeProjects(PurchaseOrder::where('facility_id', $facility->id), 'product_id')
                ->with(['translations', 'supplier.translations', 'items', 'product.translations']),
            'purchase_order', $cfFields, (array) request()->input('cff')
        )->latest()->paginate(15)->withQueryString();
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('purchase_order', $orders->pluck('id'), $facility->id);

        $base = \App\Support\FacilityAccess::scopeProjects(PurchaseOrder::where('facility_id', $facility->id), 'product_id');
        $stats = [
            'draft' => (clone $base)->where('status', 'draft')->count(),
            'sent' => (clone $base)->where('status', 'sent')->count(),
            'invoiced' => (clone $base)->where('status', 'invoiced')->count(),
            'paid' => (clone $base)->where('status', 'paid')->count(),
            'value' => (clone $base)->whereNotIn('status', ['draft', 'cancelled'])->sum('total'),
        ];

        return view('facility.procurement.index', compact('orders', 'stats', 'cfFields', 'cfColumns', 'cfValues'));
    }

    public function create()
    {
        $facility = $this->facility();

        $suppliers = Facility::whereHas('category', fn ($q) =>
            $q->whereIn('name', ['مورد', 'مصنع', 'مقاول باطن'])
        )->with('translations')->get();

        $projects = Product::where('facility_id', $facility->id)
            ->projects()
            ->with('translations')
            ->get();

        $localSuppliers = \App\Models\Supplier::where('facility_id', $facility->id)->active()->orderBy('name')->get(['id', 'name', 'phone']);

        return view('facility.procurement.create', compact('suppliers', 'projects', 'localSuppliers'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();

        $data = $request->validate(array_merge(\App\Support\Translations::rules(['title', 'description']), [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string',
            'supplier_facility_id' => 'nullable|exists:facilities,id',
            'supplier_id' => ['nullable', \Illuminate\Validation\Rule::exists('suppliers', 'id')->where('facility_id', $facility->id)],
            'supplier_name' => 'nullable|string|max:255',
            'supplier_phone' => 'nullable|string|max:30',
            'product_id' => ['nullable', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $facility->id)],
            'due_date' => 'nullable|date',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        \App\Support\CustomFields::validate($request, 'purchase_order', $facility->id);

        $po = DB::transaction(function () use ($data, $facility, $request) {
            $po = app(\App\Services\ProcurementService::class)->createOrder($facility->id, $data, $data['items']);
            if ($request->has('translations')) {
                \App\Support\Translations::sync($po, $request->input('translations'), ['title', 'description']);
            }
            \App\Support\CustomFields::save($po, $request->input('cf'));

            return $po;
        });

        return redirect()->route('facility.procurement.show', $po)
            ->with('success', __('تم إنشاء أمر الشراء'));
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);

        $purchaseOrder->load(['translations', 'supplier.translations', 'product.translations', 'items']);

        $invoice = DB::table('invoices')
            ->where('invoice_number', 'VINV-'.$purchaseOrder->reference)
            ->first();

        return view('facility.procurement.show', ['po' => $purchaseOrder, 'invoice' => $invoice]);
    }

    /** Company-defined fields never touch amounts or accounting, so they stay editable at any status. */
    public function updateFields(Request $request, PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        \App\Support\CustomFields::validate($request, 'purchase_order', $facility->id);
        \App\Support\CustomFields::save($purchaseOrder, $request->input('cf'));

        return back()->with('success', __('تم حفظ الحقول الإضافية'));
    }

    public function send(PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        if ($purchaseOrder->status !== 'draft') {
            return back()->withErrors(__('أمر الشراء ليس مسودة'));
        }
        if (blank($purchaseOrder->supplier_display_name)) {
            return back()->withErrors(__('يجب تحديد المورد قبل إرسال أمر الشراء'));
        }
        if (!$purchaseOrder->items()->exists()) {
            return back()->withErrors(__('يجب إضافة بند واحد على الأقل قبل الإرسال'));
        }
        // Above the member's approval limit the order goes up for approval instead
        if ($held = \App\Support\ApprovalChain::gate('purchase_order', (float) $purchaseOrder->total, $purchaseOrder, 'procurement.send', ['purchaseOrder' => $purchaseOrder->id], [], $purchaseOrder->reference . ' — ' . ($purchaseOrder->supplier_display_name ?? ''))) {
            return $held;
        }

        $purchaseOrder->update(['status' => 'sent']);

        foreach ($facility->users()->get() as $u) {
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => 'procurement.po_sent',
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $u->id,
                'data' => json_encode(['reference' => $purchaseOrder->reference, 'po_id' => $purchaseOrder->id], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('success', __('تم إرسال أمر الشراء للمورد'));
    }

    public function accept(PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        abort_unless($purchaseOrder->status === 'sent', 422, __('أمر الشراء ليس في حالة مرسلة'));
        // older orders could be sent without a supplier: no supplier, no supplier bill
        if (blank($purchaseOrder->supplier_display_name)) {
            return back()->withErrors(__('يجب تحديد المورد قبل قبول أمر الشراء'));
        }

        \App\Services\JournalService::batch(function () use ($purchaseOrder, $facility) {
            $purchaseOrder->update(['status' => 'invoiced']);

            // Vendor bill (accounts payable) — reuses the full invoice engine
            $invoiceId = DB::table('invoices')->insertGetId([
                'invoice_number' => 'VINV-' . $purchaseOrder->reference,
                'invoice_type' => 'purchase',
                'amount' => $purchaseOrder->subtotal,
                'tax_rate' => $purchaseOrder->tax_rate / 100,
                'tax_amount' => $purchaseOrder->tax_amount,
                'net_amount' => $purchaseOrder->total,
                'remaining_amount' => $purchaseOrder->total,
                'due_date' => $purchaseOrder->due_date,
                'status' => 'sent',
                'facility_id' => $facility->id,
                'created_by' => Auth::id(),
                'notes' => 'فاتورة مورد — ' . $purchaseOrder->reference,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Support\AuditTrail::event($facility->id, \App\Models\Invoice::class, $invoiceId, 'created', null, ['invoice_number' => 'VINV-' . $purchaseOrder->reference, 'invoice_type' => 'purchase', 'net_amount' => $purchaseOrder->total]);

            // قيد فاتورة المورد: مدين مصروف + مدين ضريبة مدخلات / دائن ذمم دائنة
            \App\Models\AccountingEntry::postToAccount(\App\Support\ContractingLedger::code($facility->id, 'materials'), 'debit', $purchaseOrder->subtotal, "تكلفة مشتريات — {$purchaseOrder->reference}", $facility->id, 'invoice', $invoiceId);
            if ($purchaseOrder->tax_amount > 0) {
                \App\Models\AccountingEntry::postToAccount('1140', 'debit', $purchaseOrder->tax_amount, "ضريبة مدخلات — {$purchaseOrder->reference}", $facility->id, 'invoice', $invoiceId);
            }
            \App\Models\AccountingEntry::postToAccount('2100', 'credit', $purchaseOrder->total, "ذمة مورد — {$purchaseOrder->reference}", $facility->id, 'invoice', $invoiceId);
        });

        return back()->with('success', __('تم قبول أمر الشراء — ولدت فاتورة مورد'));
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        // goods may arrive before or after the supplier is paid
        abort_unless(in_array($purchaseOrder->status, ['invoiced', 'paid'], true), 422, __('الاستلام بعد التفويتر فقط'));

        $data = $request->validate([
            'items' => 'required|array',
            'items.*' => 'nullable|numeric|min:0',
        ]);

        \App\Services\JournalService::batch(function () use ($data, $purchaseOrder, $facility) {
            foreach ($purchaseOrder->items as $item) {
                $add = min((float) ($data['items'][$item->id] ?? 0), (float) $item->quantity - (float) $item->received_qty);
                if ($add > 0) {
                    $item->increment('received_qty', $add);
                    \App\Models\InventoryMovement::create([
                        'facility_id' => $facility->id,
                        'product_id' => $purchaseOrder->product_id,
                        'purchase_order_item_id' => $item->id,
                        'description' => $item->description,
                        'unit' => $item->unit,
                        'quantity' => $add,
                        'type' => 'in',
                        'notes' => 'استلام — '.$purchaseOrder->reference,
                        'created_by' => Auth::id(),
                    ]);
                }
            }
            $purchaseOrder->load('items');
            if ($purchaseOrder->status !== 'paid' && $purchaseOrder->items->every(fn ($i) => $i->received_qty >= $i->quantity)) {
                $purchaseOrder->update(['status' => 'completed']);
            }
        });

        return back()->with('success', __('تم تسجيل الاستلام'));
    }

    public function inventory()
    {
        $facility = $this->facility();

        $stock = \App\Models\InventoryMovement::where('facility_id', $facility->id)
            ->selectRaw('description, unit, sum(case when type = "in" then quantity else -quantity end) as stock')
            ->groupBy('description', 'unit')
            ->having('stock', '>', 0)
            ->orderBy('description')
            ->get();

        $movements = \App\Models\InventoryMovement::where('facility_id', $facility->id)
            ->with(['product.translations', 'creator'])
            ->latest()
            ->limit(50)
            ->get();

        $projects = Product::where('facility_id', $facility->id)
            ->projects()
            ->with('translations')
            ->get();

        $warehouses = \App\Models\Warehouse::where('facility_id', $facility->id)->where('is_active', true)->with('translations')->orderBy('code')->get();

        return view('facility.procurement.inventory', compact('stock', 'movements', 'projects', 'warehouses'));
    }

    public function issue(Request $request)
    {
        $facility = $this->facility();

        $data = $request->validate([
            'description' => 'required|string|max:255',
            'unit' => 'nullable|string|max:20',
            'quantity' => 'required|numeric|min:0.001',
            'product_id' => ['required', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $facility->id)],
            'notes' => 'nullable|string|max:255',
            'warehouse_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('facility_id', $facility->id)],
        ]);
        $warehouseId = $data['warehouse_id'] ?? null;
        $hasWarehouses = \App\Models\Warehouse::where('facility_id', $facility->id)->exists();

        // With more than one store, stock is checked in the store the material is issued from
        $stock = $hasWarehouses
            ? app(\App\Services\SiteOperationsService::class)->stockOf($facility->id, $warehouseId, $data['description'], $data['unit'] ?? null)
            : \App\Models\InventoryMovement::where('facility_id', $facility->id)
            ->where('description', $data['description'])
            ->where(function ($q) use ($data) {
                $q->where('unit', $data['unit'] ?? '')->orWhereNull('unit');
            })
            ->selectRaw('sum(case when type = "in" then quantity else -quantity end) as s')
            ->value('s') ?? 0;

        if ((float) $stock < (float) $data['quantity']) {
            return back()->withInput()->withErrors(['quantity' => __('الكمية المصروفة تتجاوز المخزون المتاح') . ' (' . rtrim(rtrim(number_format((float) $stock, 3, '.', ''), '0'), '.') . ')']);
        }

        \App\Models\InventoryMovement::create([
            'facility_id' => $facility->id,
            'product_id' => $data['product_id'],
            'description' => $data['description'],
            'unit' => $data['unit'] ?? null,
            'quantity' => $data['quantity'],
            'type' => 'out',
            'warehouse_id' => $warehouseId,
            'reason' => 'issue',
            'notes' => $data['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return back()->with('success', __('تم صرف المواد على المشروع'));
    }

    public function pay(Request $request, PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        abort_if(in_array($purchaseOrder->status, ['draft', 'sent', 'cancelled', 'paid']), 422, __('لا يمكن السداد بهذه الحالة'));

        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank_transfer,credit_card,check,online',
            'reference_number' => 'nullable|string|max:100',
        ]);

        $invoice = DB::table('invoices')
            ->where('invoice_number', 'VINV-'.$purchaseOrder->reference)
            ->first();
        abort_unless($invoice, 422, __('لا توجد فاتورة مورد لهذا الأمر'));
        $payAmount = min((float) $data['amount'], (float) $invoice->remaining_amount);
        if ($held = \App\Support\ApprovalChain::gate('supplier_payment', $payAmount, $purchaseOrder, 'procurement.pay', ['purchaseOrder' => $purchaseOrder->id], $data, $purchaseOrder->reference . ' — ' . ($purchaseOrder->supplier_display_name ?? ''))) {
            return $held;
        }

        \App\Services\JournalService::batch(function () use ($data, $invoice, $purchaseOrder, $facility) {
            $amount = min((float) $data['amount'], (float) $invoice->remaining_amount);

            $paymentId = DB::table('payments')->insertGetId([
                'invoice_id' => $invoice->id,
                'payment_method' => $data['payment_method'],
                'amount' => $amount,
                'payment_date' => now(),
                'reference_number' => $data['reference_number'] ?? null,
                'status' => 'confirmed',
                'facility_id' => $facility->id,
                'created_by' => Auth::id(),
                'notes' => 'سداد مورد — '.$purchaseOrder->reference,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Support\AuditTrail::event($facility->id, \App\Models\Payment::class, $paymentId, 'created', null, ['amount' => $amount, 'payment_method' => $data['payment_method'], 'reference_number' => $data['reference_number'] ?? null, 'status' => 'confirmed', 'notes' => 'سداد مورد — ' . $purchaseOrder->reference]);

            // قيد السداد: مدين ذمم دائنة / دائن بنك
            \App\Models\AccountingEntry::postToAccount('2100', 'debit', $amount, "سداد مورد — {$purchaseOrder->reference}", $facility->id, 'payment', $invoice->id);
            // Cash comes out of the cash box (1100), everything else out of the bank (1200)
            $fromAccount = $data['payment_method'] === 'cash' ? '1100' : '1200';
            \App\Models\AccountingEntry::postToAccount($fromAccount, 'credit', $amount, ($fromAccount === '1100' ? 'دفعة نقدية لمورد' : 'دفعة بنك لمورد') . " — {$purchaseOrder->reference}", $facility->id, 'payment', $invoice->id);

            // Numbered payment voucher for this supplier payment
            app(\App\Services\AccountingControlsService::class)->voucherForPayment(\App\Models\Payment::find($paymentId));

            $remaining = $invoice->remaining_amount - $amount;
            DB::table('invoices')->where('id', $invoice->id)->update([
                'paid_amount' => ($invoice->paid_amount ?? 0) + $amount,
                'remaining_amount' => max(0, $remaining),
                'status' => $remaining <= 0 ? 'paid' : $invoice->status,
                'updated_at' => now(),
            ]);

            if ($remaining <= 0) {
                $purchaseOrder->update(['status' => 'paid']);
            }
        });

        return back()->with('success', __('تم تسجيل سداد المورد'));
    }

    public function cancel(PurchaseOrder $purchaseOrder)
    {
        $facility = $this->facility();
        abort_unless($purchaseOrder->facility_id === $facility->id, 404);
        abort_if(in_array($purchaseOrder->status, ['invoiced', 'paid']), 422, __('لا يمكن إلغاء أمر مفوتر'));

        $purchaseOrder->update(['status' => 'cancelled']);

        return back()->with('success', __('تم إلغاء أمر الشراء'));
    }
}

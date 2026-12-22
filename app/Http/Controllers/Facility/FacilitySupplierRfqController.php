<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplierRfq;
use App\Services\ProcurementService;
use App\Support\DocumentNumber;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Requests for quotation to several suppliers, the comparison of their quotes, and awarding one as a purchase order. */
class FacilitySupplierRfqController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(SupplierRfq $rfq): SupplierRfq
    {
        abort_unless((int) $rfq->facility_id === (int) $this->facility()->id, 404);
        abort_unless($rfq->product_id === null || FacilityAccess::canSeeProject(Auth::user(), $rfq->product_id), 403);

        return $rfq;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $rfqs = FacilityAccess::scopeProjects(SupplierRfq::where('facility_id', $facility->id), 'product_id')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->withCount(['items', 'quotes'])->with('project.translations')
            ->latest('id')->paginate(15)->withQueryString();

        return view('facility.rfqs.index', compact('rfqs'));
    }

    public function create()
    {
        $facility = $this->facility();
        $projects = FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id)->projects())->with('translations')->get();

        return view('facility.rfqs.create', compact('projects'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['title', 'description']), [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('facility_id', $facility->id)],
            'due_date' => 'nullable|date',
            'items' => 'required|array|min:1|max:200',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999',
        ]));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        abort_unless(empty($data['product_id']) || FacilityAccess::canSeeProject(Auth::user(), $data['product_id']), 403);

        $rfq = DB::transaction(function () use ($data, $facility, $request) {
            $rfq = SupplierRfq::create([
                'facility_id' => $facility->id,
                'number' => DocumentNumber::next($facility->id, 'supplier_rfqs', 'number', 'RFQ'),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'product_id' => $data['product_id'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'status' => 'open',
                'created_by' => Auth::id(),
            ]);
            foreach (array_values($data['items']) as $i => $item) {
                $rfq->items()->create(['description' => $item['description'], 'unit' => $item['unit'] ?? null, 'quantity' => $item['quantity'], 'sort' => $i]);
            }
            \App\Support\Translations::syncFromRequest($rfq, $request, ['title', 'description'], 'title');

            return $rfq;
        });

        return redirect()->route('facility.rfqs.show', $rfq)->with('success', __('تم إنشاء طلب عروض الأسعار'));
    }

    /** The comparison: one column per supplier, the lowest price of each line and the lowest total marked. */
    public function show(SupplierRfq $rfq)
    {
        $this->own($rfq)->load(['items', 'quotes.supplier', 'quotes.lines', 'project.translations', 'purchaseOrder']);
        $quotes = $rfq->quotes->sortBy('total')->values();
        $prices = [];   // [item id][quote id] => unit price
        foreach ($quotes as $q) {
            foreach ($q->lines as $l) {
                $prices[$l->supplier_rfq_item_id][$q->id] = $l->unit_price;
            }
        }
        $bestLine = collect($prices)->map(fn ($row) => min($row));
        $bestQuoteId = $quotes->first()?->id;
        $quoted = $quotes->pluck('supplier_id')->all();
        $suppliers = Supplier::where('facility_id', $rfq->facility_id)->active()->whereNotIn('id', $quoted)->orderBy('name')->get(['id', 'name']);

        return view('facility.rfqs.show', compact('rfq', 'quotes', 'prices', 'bestLine', 'bestQuoteId', 'suppliers'));
    }

    /** Record (or replace) one supplier's prices for every line. */
    public function storeQuote(Request $request, SupplierRfq $rfq)
    {
        $this->own($rfq);
        if ($rfq->status !== 'open') {
            throw ValidationException::withMessages(['supplier_id' => __('الطلب مغلق ولا يقبل عروضا جديدة')]);
        }
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('facility_id', $rfq->facility_id)],
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'delivery_days' => 'nullable|integer|min:0|max:3650',
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'prices' => 'required|array',
            'prices.*' => 'required|numeric|min:0|max:999999999',
        ]);
        $items = $rfq->items()->get();
        $missing = $items->pluck('id')->diff(array_map('intval', array_keys($data['prices'])));
        if ($missing->isNotEmpty() || count($data['prices']) !== $items->count()) {
            throw ValidationException::withMessages(['prices' => __('أدخل سعرا لكل بند في الطلب')]);
        }

        DB::transaction(function () use ($rfq, $data, $items) {
            $taxRate = (float) ($data['tax_rate'] ?? 15);
            $quote = SupplierQuote::updateOrCreate(
                ['supplier_rfq_id' => $rfq->id, 'supplier_id' => $data['supplier_id']],
                ['tax_rate' => $taxRate, 'delivery_days' => $data['delivery_days'] ?? null, 'valid_until' => $data['valid_until'] ?? null, 'notes' => $data['notes'] ?? null]
            );
            $quote->lines()->delete();
            $subtotal = 0;
            foreach ($items as $item) {
                $price = round((float) $data['prices'][$item->id], 4);
                $total = round($price * (float) $item->quantity, 2);
                $subtotal += $total;
                $quote->lines()->create(['supplier_rfq_item_id' => $item->id, 'unit_price' => $price, 'total' => $total]);
            }
            $tax = round($subtotal * $taxRate / 100, 2);
            $quote->update(['subtotal' => round($subtotal, 2), 'tax_amount' => $tax, 'total' => round($subtotal + $tax, 2)]);
        });

        return redirect()->route('facility.rfqs.show', $rfq)->with('success', __('تم حفظ عرض المورد'));
    }

    /** Choose a quote: the request closes and a draft purchase order is made from the chosen supplier's prices. */
    public function award(Request $request, SupplierRfq $rfq)
    {
        $this->own($rfq);
        $data = $request->validate(['quote_id' => 'required|integer']);

        $po = DB::transaction(function () use ($rfq, $data) {
            $locked = SupplierRfq::whereKey($rfq->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'open') {
                throw ValidationException::withMessages(['quote_id' => __('تمت ترسية هذا الطلب أو إلغاؤه')]);
            }
            $quote = $locked->quotes()->with(['lines.item', 'supplier'])->find($data['quote_id'])
                ?? throw ValidationException::withMessages(['quote_id' => __('العرض غير موجود في هذا الطلب')]);

            $po = app(ProcurementService::class)->createOrder($locked->facility_id, [
                'title' => $locked->title,
                'description' => trim(($locked->description ? $locked->description . "\n" : '') . __('من طلب عروض الأسعار') . ' ' . $locked->number),
                'supplier_id' => $quote->supplier_id,
                'product_id' => $locked->product_id,
                'due_date' => $locked->due_date?->toDateString(),
                'tax_rate' => $quote->tax_rate,
            ], $quote->lines->map(fn ($l) => [
                'description' => $l->item->description, 'unit' => $l->item->unit, 'quantity' => $l->item->quantity, 'unit_price' => $l->unit_price,
            ])->all());

            $locked->update(['status' => 'awarded', 'awarded_quote_id' => $quote->id, 'purchase_order_id' => $po->id]);

            return $po;
        });

        return redirect()->route('facility.procurement.show', $po)->with('success', __('تمت الترسية وإنشاء أمر شراء مسودة'));
    }

    public function cancel(SupplierRfq $rfq)
    {
        $this->own($rfq);
        abort_unless($rfq->status === 'open', 422, __('لا يمكن إلغاء الطلب في حالته الحالية'));
        $rfq->update(['status' => 'cancelled']);

        return redirect()->route('facility.rfqs.show', $rfq)->with('success', __('تم إلغاء الطلب'));
    }
}

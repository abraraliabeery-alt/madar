<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentMaintenance;
use App\Models\InspectionTemplate;
use App\Models\InventoryMovement;
use App\Models\Ncr;
use App\Models\PettyCashFund;
use App\Models\PettyCashTransaction;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\SafetyIncident;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\SiteOperationsService;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Company-level site operations: equipment register and maintenance, petty cash funds,
 * quality & safety (checklist templates, KPIs, open NCRs) and warehouses with stock counts.
 */
class FacilitySiteOpsController extends Controller
{
    public function __construct(private SiteOperationsService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function mine($model)
    {
        abort_unless((int) $model->facility_id === (int) $this->facility()->id, 404);

        return $model;
    }

    private function projects(int $facilityId)
    {
        return FacilityAccess::scopeProjects(Product::query())->where('facility_id', $facilityId)->projects()->with('translations')->orderByDesc('id')->get();
    }

    // ================================================================= equipment

    public function equipment(Request $request)
    {
        $facility = $this->facility();
        $from = $request->input('from', today()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());
        $equipment = Equipment::where('facility_id', $facility->id)->with(['translations', 'currentProject.translations'])->orderBy('code')->get();
        $report = $this->svc->equipmentReport($facility->id, $from, $to);
        $maintenances = EquipmentMaintenance::where('facility_id', $facility->id)->with(['equipment.translations', 'translations'])->orderByDesc('maintenance_date')->limit(50)->get();
        $projects = $this->projects($facility->id)->keyBy('id');

        return view('facility.site-ops.equipment', compact('equipment', 'report', 'maintenances', 'projects', 'from', 'to'));
    }

    private function equipmentRules(int $facilityId, ?Equipment $e = null): array
    {
        return array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'code' => ['required', 'string', 'max:30', Rule::unique('equipment', 'code')->where('facility_id', $facilityId)->ignore($e?->id)],
            'category' => ['required', Rule::in(Equipment::CATEGORIES)],
            'plate_number' => 'nullable|string|max:40',
            'ownership' => 'required|in:owned,rented',
            'hourly_rate' => 'required|numeric|min:0|max:100000',
            'status' => ['nullable', Rule::in(Equipment::STATUSES)],
            'meter_hours' => 'nullable|numeric|min:0',
            'service_interval_hours' => 'nullable|integer|min:0|max:100000',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|numeric|min:0',
        ]);
    }

    public function storeEquipment(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->equipmentRules($facility->id));
        \App\Support\CustomFields::validate($request, 'equipment', $facility->id);
        $e = Equipment::create(collect($data)->except('name')->all() + ['facility_id' => $facility->id, 'status' => $data['status'] ?? 'available', 'meter_hours' => $data['meter_hours'] ?? 0]);
        \App\Support\Translations::syncFromRequest($e, $request, ['name']);
        \App\Support\CustomFields::save($e, $request->input('cf'));

        return back()->with('success', __('تمت إضافة المعدة'));
    }

    public function updateEquipment(Request $request, Equipment $equipment)
    {
        $this->mine($equipment);
        $data = $request->validate($this->equipmentRules($equipment->facility_id, $equipment));
        \App\Support\CustomFields::validate($request, 'equipment', $equipment->facility_id);
        $equipment->update(collect($data)->except('name')->all());
        \App\Support\Translations::syncFromRequest($equipment, $request, ['name']);
        \App\Support\CustomFields::save($equipment, $request->input('cf'));

        return back()->with('success', __('تم حفظ المعدة'));
    }

    public function storeMaintenance(Request $request, Equipment $equipment)
    {
        $this->mine($equipment);
        $data = $request->validate(\App\Support\Translations::rules(['description']) + [
            'type' => 'required|in:preventive,repair,inspection',
            'maintenance_date' => 'required|date|before_or_equal:today',
            'meter_hours' => 'nullable|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'vat_amount' => 'nullable|numeric|min:0',
            'paid_from' => 'nullable|required_with:cost|in:1100,1200,2100',
            'next_due_date' => 'nullable|date|after:maintenance_date',
            'description' => 'required_without:translations|nullable|string|max:500',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $m = $this->svc->recordMaintenance($equipment, $data);
        \App\Support\Translations::sync($m, $request->input('translations'), ['description']);

        return back()->with('success', __('تم تسجيل الصيانة'));
    }

    // ================================================================= petty cash

    public function pettyCash()
    {
        $facility = $this->facility();
        $funds = PettyCashFund::where('facility_id', $facility->id)->with(['translations', 'custodian', 'project.translations'])->get()
            ->map(fn ($f) => ['fund' => $f, 'balance' => $this->svc->fundBalance($f)]);
        $pending = PettyCashTransaction::where('facility_id', $facility->id)->where('status', 'pending')
            ->with(['translations', 'fund.translations', 'project.translations'])->orderBy('transaction_date')->get();
        $recent = PettyCashTransaction::where('facility_id', $facility->id)->where('status', '!=', 'pending')
            ->with(['translations', 'fund.translations', 'project.translations'])->orderByDesc('transaction_date')->orderByDesc('id')->limit(50)->get();
        $users = \App\Models\User::whereIn('id', $facility->users()->pluck('users.id')->push(Auth::id()))->orderBy('name')->get();
        $projects = $this->projects($facility->id);

        return view('facility.site-ops.petty-cash', compact('funds', 'pending', 'recent', 'users', 'projects'));
    }

    public function storeFund(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'custodian_user_id' => 'required|integer|exists:users,id',
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $facility->id)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))],
            'limit_amount' => 'nullable|numeric|min:0',
        ]));
        $fund = PettyCashFund::create([
            'facility_id' => $facility->id,
            'product_id' => $data['product_id'] ?? null,
            'custodian_user_id' => $data['custodian_user_id'],
            'limit_amount' => $data['limit_amount'] ?? 0,
            'status' => 'active',
        ]);
        \App\Support\Translations::syncFromRequest($fund, $request, ['name']);

        return back()->with('success', __('تم فتح العهدة'));
    }

    public function topUp(Request $request, PettyCashFund $fund)
    {
        $this->mine($fund);
        $data = $request->validate(\App\Support\Translations::rules(['description'], false) + [
            'amount' => 'required|numeric|min:0.01',
            'paid_from' => 'required|in:1100,1200',
            'transaction_date' => 'required|date|before_or_equal:today',
            'description' => 'nullable|string|max:500',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $tx = $this->svc->topUp($fund, $data);
        \App\Support\Translations::sync($tx, $request->input('translations'), ['description']);

        return back()->with('success', __('تم تعزيز العهدة'));
    }

    public function returnCash(Request $request, PettyCashFund $fund)
    {
        $this->mine($fund);
        $data = $request->validate(\App\Support\Translations::rules(['description'], false) + [
            'amount' => 'required|numeric|min:0.01',
            'paid_from' => 'required|in:1100,1200',
            'transaction_date' => 'required|date|before_or_equal:today',
            'description' => 'nullable|string|max:500',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $tx = $this->svc->returnCash($fund, $data);
        \App\Support\Translations::sync($tx, $request->input('translations'), ['description']);

        return back()->with('success', __('تم استلام المبلغ المرجع من العهدة'));
    }

    /** A company expense from a fund (not tied to a project): approved later as overhead. */
    public function storeFundExpense(Request $request, PettyCashFund $fund)
    {
        $this->mine($fund);
        $data = $request->validate(\App\Support\Translations::rules(['description']) + [
            'transaction_date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|min:0.01',
            'vat_amount' => 'nullable|numeric|min:0',
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $fund->facility_id)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))],
            'cost_type' => ['nullable', Rule::in(ProjectCostEntry::TYPES)],
            'receipt_number' => 'nullable|string|max:60',
            'supplier_name' => 'nullable|string|max:150',
            'description' => 'required_without:translations|nullable|string|max:500',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $tx = $this->svc->addExpense($fund, $data + ['product_id' => $data['product_id'] ?? null]);
        \App\Support\Translations::sync($tx, $request->input('translations'), ['description']);

        return back()->with('success', __('تم تسجيل المصروف وينتظر الاعتماد'));
    }

    public function decideExpense(Request $request, PettyCashTransaction $tx)
    {
        $this->mine($tx);
        $request->validate(['decision' => 'required|in:approve,reject']);
        $request->input('decision') === 'approve' ? $this->svc->approveExpense($tx) : $this->svc->rejectExpense($tx);

        return back()->with('success', $request->input('decision') === 'approve' ? __('تم اعتماد المصروف') : __('تم رفض المصروف'));
    }

    // ================================================================= quality & safety

    public function hse()
    {
        $facility = $this->facility();
        $kpis = $this->svc->safetyKpis($facility->id);
        $templates = InspectionTemplate::where('facility_id', $facility->id)->with(['translations', 'items.translations'])->orderBy('kind')->get();
        $ids = FacilityAccess::visibleProjectIds(Auth::user());
        $ncrs = Ncr::where('facility_id', $facility->id)->where('status', '!=', 'closed')->when($ids !== null, fn ($q) => $q->whereIn('product_id', $ids))
            ->with(['translations', 'subcontract.translations'])->orderBy('due_date')->get();
        $incidents = SafetyIncident::where('facility_id', $facility->id)->when($ids !== null, fn ($q) => $q->whereIn('product_id', $ids))
            ->with('translations')->orderByDesc('occurred_at')->limit(30)->get();
        $projects = $this->projects($facility->id)->keyBy('id');

        return view('facility.site-ops.hse', compact('kpis', 'templates', 'ncrs', 'incidents', 'projects'));
    }

    public function storeTemplate(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'kind' => 'required|in:quality,safety',
            'items' => 'required',
            'items.*' => 'nullable|string|max:500',
        ]));
        // items تصل كمصفوفة حقول (بند لكل حقل) أو نص متعدد الأسطر للتوافق
        $rawItems = is_array($data['items']) ? $data['items'] : preg_split('/\r\n|\r|\n/', (string) $data['items']);
        $lines = collect($rawItems)->map(fn ($l) => trim(is_array($l) ? ($l['text'] ?? '') : (string) $l))->filter()->values();
        abort_if($lines->isEmpty(), 422, __('اكتب بند فحص واحد على الأقل'));
        DB::transaction(function () use ($facility, $data, $lines, $request) {
            $t = InspectionTemplate::create(['facility_id' => $facility->id, 'kind' => $data['kind'], 'is_active' => true]);
            \App\Support\Translations::syncFromRequest($t, $request, ['name']);
            foreach ($lines as $i => $text) {
                $item = $t->items()->create(['sort' => $i + 1]);
                $item->translations()->create(['locale' => app()->getLocale(), 'text' => mb_substr($text, 0, 500)]);
            }
        });

        return back()->with('success', __('تمت إضافة قائمة الفحص'));
    }

    public function toggleTemplate(InspectionTemplate $template)
    {
        $this->mine($template);
        $template->update(['is_active' => !$template->is_active]);

        return back()->with('success', $template->is_active ? __('تم تفعيل القائمة') : __('تم إيقاف القائمة'));
    }

    // ================================================================= warehouses

    public function warehouses(Request $request)
    {
        $facility = $this->facility();
        $warehouses = Warehouse::where('facility_id', $facility->id)->with(['translations', 'project.translations'])->orderBy('code')->get();
        $selected = $request->input('warehouse', 'main');
        $warehouseId = $selected === 'main' ? null : (int) $selected;
        abort_if($warehouseId && !$warehouses->contains('id', $warehouseId), 404);
        $stock = $this->svc->stockIn($facility->id, $warehouseId)->filter(fn ($r) => abs($r->stock) >= 0.0005)->values();
        $items = InventoryMovement::where('facility_id', $facility->id)->select('description', 'unit')->distinct()->orderBy('description')->get();
        $movements = InventoryMovement::where('facility_id', $facility->id)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId), fn ($q) => $q->whereNull('warehouse_id'))
            ->with(['product.translations', 'creator'])->latest()->limit(40)->get();
        $counts = StockCount::where('facility_id', $facility->id)->withCount('lines')->with('warehouse.translations')->orderByDesc('id')->limit(20)->get();
        $projects = $this->projects($facility->id);

        return view('facility.site-ops.warehouses', compact('warehouses', 'selected', 'warehouseId', 'stock', 'items', 'movements', 'counts', 'projects'));
    }

    public function storeWarehouse(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $facility->id)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))],
        ]));
        $n = Warehouse::where('facility_id', $facility->id)->count() + 1;
        while (Warehouse::where('facility_id', $facility->id)->where('code', 'WH-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }
        $wh = Warehouse::create(['facility_id' => $facility->id, 'code' => 'WH-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'product_id' => $data['product_id'] ?? null, 'is_active' => true]);
        \App\Support\Translations::syncFromRequest($wh, $request, ['name']);

        return redirect()->route('facility.warehouses.index', ['warehouse' => $wh->id])->with('success', __('تمت إضافة المستودع'));
    }

    private function warehouseParam($v, int $facilityId): ?int
    {
        if ($v === null || $v === '' || $v === 'main') {
            return null;
        }
        abort_unless(Warehouse::where('facility_id', $facilityId)->whereKey((int) $v)->exists(), 422, __('مستودع غير صحيح'));

        return (int) $v;
    }

    public function transfer(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'from' => 'required',
            'to' => 'required',
            'description' => 'required|string|max:255',
            'unit' => 'nullable|string|max:20',
            'quantity' => 'required|numeric|min:0.001',
            'notes' => 'nullable|string|max:255',
        ]);
        $this->svc->transfer($facility->id, $this->warehouseParam($data['from'], $facility->id), $this->warehouseParam($data['to'], $facility->id), $data);

        return back()->with('success', __('تم التحويل بين المستودعات'));
    }

    public function startCount(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(['warehouse' => 'required|string', 'count_date' => 'required|date|before_or_equal:today']);
        $count = $this->svc->startCount($facility->id, $this->warehouseParam($data['warehouse'], $facility->id), $data['count_date']);

        return redirect()->route('facility.warehouses.counts.show', $count)->with('success', __('تم فتح الجرد — أدخل الكميات الفعلية'));
    }

    public function showCount(StockCount $count)
    {
        $this->mine($count);
        $count->load(['lines', 'warehouse.translations']);

        return view('facility.site-ops.stock-count', compact('count'));
    }

    public function updateCount(Request $request, StockCount $count)
    {
        $this->mine($count);
        abort_unless($count->status === 'draft', 422, __('الجرد مرحل من قبل'));
        $data = $request->validate([
            'lines' => 'nullable|array',
            'lines.*.counted_qty' => 'nullable|numeric|min:0',
            'lines.*.unit_cost' => 'nullable|numeric|min:0',
            'new' => 'nullable|array',
            'new.*.description' => 'nullable|string|max:255',
            'new.*.unit' => 'nullable|string|max:20',
            'new.*.counted_qty' => 'nullable|numeric|min:0',
        ]);
        DB::transaction(function () use ($count, $data) {
            foreach ($count->lines as $line) {
                if (array_key_exists($line->id, $data['lines'] ?? [])) {
                    $line->update([
                        'counted_qty' => $data['lines'][$line->id]['counted_qty'] ?? null,
                        'unit_cost' => $data['lines'][$line->id]['unit_cost'] ?? null,
                    ]);
                }
            }
            // Items found on the shelves that the books don't show
            foreach ($data['new'] ?? [] as $n) {
                if (filled($n['description'] ?? null) && ($n['counted_qty'] ?? null) !== null) {
                    $count->lines()->create(['description' => $n['description'], 'unit' => $n['unit'] ?? null, 'system_qty' => 0, 'counted_qty' => $n['counted_qty']]);
                }
            }
        });
        if ($request->boolean('post')) {
            $n = $this->svc->postCount($count->fresh('lines'));

            return redirect()->route('facility.warehouses.counts.show', $count)->with('success', __('تم ترحيل الجرد وتسوية الفروقات') . ' (' . $n . ')');
        }

        return back()->with('success', __('تم حفظ كميات الجرد'));
    }
}

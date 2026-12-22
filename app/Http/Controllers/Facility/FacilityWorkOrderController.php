<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\SampleOrder;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use App\Support\CustomFields;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Production orders of the company's own factory (activity: manufacturing). */
class FacilityWorkOrderController extends Controller
{
    public function __construct(private WorkOrderService $service)
    {
    }

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(WorkOrder $order): WorkOrder
    {
        abort_unless((int) $order->facility_id === (int) $this->facility()->id, 404);

        return $order;
    }

    private function rules($facility): array
    {
        return \App\Support\Translations::rules(['title', 'description']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            // Fallback for programmatic writes (API, seeders): a bare name registers the client.
            'client_name' => 'nullable|string|max:255',
            'sample_order_id' => ['nullable', Rule::exists('sample_orders', 'id')->where('facility_id', $facility->id)],
            'project_ref' => ['nullable', 'regex:/^(p|r):\d+$/'],
            'assigned_to' => ['nullable', Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
            'due_date' => 'nullable|date',
            'priority' => ['required', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'items' => 'required|array|min:1|max:200',
            'items.*.description' => 'required|string|max:255',
            'items.*.recipe_id' => ['nullable', Rule::exists('production_recipes', 'id')->where('facility_id', $facility->id)],
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999',
        ];
    }

    private function formData($facility, ?WorkOrder $order = null): array
    {
        return [
            'samples' => SampleOrder::where('facility_id', $facility->id)->whereIn('status', ['approved', 'closed'])->latest('id')->get(['id', 'number', 'title']),
            'clients' => \App\Support\FacilityClients::options($facility),
            'projects' => \App\Support\FacilityProjects::forClient($facility, $order?->facilityClient),
            'team' => \App\Models\Employee::where('facility_id', $facility->id)->where('status', 'active')
                ->whereNotNull('user_id')->with('user:id,name')->get(),
            'recipes' => \App\Models\ProductionRecipe::where('facility_id', $facility->id)->orderBy('name')->get(['id', 'name']),
        ];
    }

    public function clientProjects(Request $request)
    {
        $facility = $this->facility();
        $client = \App\Models\Client::resolve($facility, (int) $request->query('client'));

        return response()->json(\App\Support\FacilityProjects::forClient($facility, $client));
    }

    private function syncItems(WorkOrder $order, array $items): void
    {
        $order->items()->delete();
        foreach (array_values($items) as $i => $item) {
            $order->items()->create(['description' => $item['description'], 'recipe_id' => $item['recipe_id'] ?? null, 'unit' => $item['unit'] ?? null, 'quantity' => $item['quantity'], 'sort' => $i]);
        }
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $cfFields = CustomFields::fields('work_order', $facility->id);

        $query = WorkOrder::where('facility_id', $facility->id)->with(['assignee', 'items'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%' . $request->search . '%')
                ->orWhere('title', 'like', '%' . $request->search . '%')
                ->orWhere('client_name', 'like', '%' . $request->search . '%')));
        CustomFields::applyFilters($query, 'work_order', $cfFields, (array) $request->input('cff'));

        $orders = $query->latest('id')->paginate(15)->withQueryString();
        $counts = WorkOrder::where('facility_id', $facility->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = CustomFields::valuesForMany('work_order', $orders->pluck('id'), $facility->id);

        return view('facility.workorders.index', compact('orders', 'counts', 'cfFields', 'cfColumns', 'cfValues'));
    }

    /** Daily production register: what each technician produced, per day. */
    public function productionLog(Request $request)
    {
        $facility = $this->facility();
        $date = $request->input('date', today()->toDateString());

        $entries = \App\Models\WorkOrderProduction::whereHas('workOrder', fn ($q) => $q->where('facility_id', $facility->id))
            ->whereDate('created_at', $date)
            ->when($request->filled('technician'), fn ($q) => $q->where('user_id', (int) $request->technician))
            ->with(['workOrder:id,number,title', 'item:id,description,unit', 'user:id,name'])
            ->latest('id')->paginate(30)->withQueryString();

        $perTechnician = \App\Models\WorkOrderProduction::whereHas('workOrder', fn ($q) => $q->where('facility_id', $facility->id))
            ->whereDate('created_at', $date)
            ->selectRaw('user_id, sum(quantity) total, count(*) ops')->groupBy('user_id')->get()
            ->map(fn ($r) => ['user_id' => $r->user_id, 'total' => (float) $r->total, 'ops' => (int) $r->ops,
                'name' => \App\Models\User::whereKey($r->user_id)->value('name') ?? '—']);

        // orders each technician currently holds in production (their open tasks)
        $openTasks = WorkOrder::where('facility_id', $facility->id)->where('status', 'in_production')
            ->whereNotNull('assigned_to')->with('assignee:id,name')
            ->get(['id', 'number', 'title', 'assigned_to', 'due_date'])
            ->groupBy('assigned_to');

        $team = \App\Models\User::whereIn('id', \App\Models\WorkOrderProduction::whereHas('workOrder', fn ($q) => $q->where('facility_id', $facility->id))->select('user_id'))
            ->orderBy('name')->get(['id', 'name']);

        return view('facility.workorders.log', compact('entries', 'perTechnician', 'openTasks', 'team', 'date'));
    }

    public function create(Request $request)
    {
        $facility = $this->facility();
        $order = new WorkOrder(['priority' => 'normal']);
        // an approved sample can be turned into a production order in one click
        $sample = $request->filled('sample') ? SampleOrder::where('facility_id', $facility->id)->find($request->sample) : null;
        if ($sample) {
            $client = \App\Models\Client::resolve($facility, $sample->client_id, $sample->client_name);
            $order->fill(['title' => $sample->title, 'client_id' => $client?->id, 'client_name' => $client?->name, 'sample_order_id' => $sample->id, 'product_id' => $sample->product_id]);
        }

        return view('facility.workorders.form', ['order' => $order, 'lines' => $sample ? [['description' => $sample->title, 'unit' => '', 'quantity' => 1]] : [['description' => '', 'unit' => '', 'quantity' => 1]]] + $this->formData($facility, $order));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        CustomFields::validate($request, 'work_order', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);
        $data['client_id'] = $client?->id;
        $data['client_name'] = $client?->name;
        $data = array_merge(collect($data)->except('project_ref')->all(), \App\Support\FacilityProjects::parseRef($facility, $data['project_ref'] ?? null));

        $order = DB::transaction(function () use ($data, $facility, $request) {
            $order = WorkOrder::create(array_merge(collect($data)->except(['items', 'translations'])->all(), [
                'facility_id' => $facility->id,
                'number' => DocumentNumber::next($facility->id, 'work_orders', 'number', 'WO'),
                'requested_by' => Auth::id(),
                'status' => 'draft',
            ]));
            $this->syncItems($order, $data['items']);
            \App\Support\Translations::syncFromRequest($order, $request, ['title', 'description'], 'title');
            $order->events()->create(['action' => 'created', 'from_status' => null, 'to_status' => 'draft', 'user_id' => Auth::id()]);
            CustomFields::save($order, $request->input('cf'));

            return $order;
        });

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم إنشاء أمر العمل'));
    }

    public function show(WorkOrder $order)
    {
        $this->own($order);
        $order->load(['items.recipe', 'productions.item', 'productions.user', 'events.user', 'sample', 'project.translations', 'reProject', 'assignee', 'requester']);
        $actions = $this->service->available($order, Auth::user());
        $materials = $this->service->materials($order);
        $stockItems = \App\Models\InventoryMovement::where('facility_id', $order->facility_id)
            ->selectRaw('description, unit, sum(case when type = "in" then quantity else -quantity end) as stock')
            ->groupBy('description', 'unit')->having('stock', '>', 0)->orderBy('description')->get();
        $warehouses = \App\Models\Warehouse::where('facility_id', $order->facility_id)->where('is_active', true)->with('translations')->orderBy('code')->get();
        // units the company already uses, as suggestions only — any new unit stays free text
        $knownUnits = \App\Models\InventoryMovement::where('facility_id', $order->facility_id)
            ->whereNotNull('unit')->where('unit', '!=', '')->distinct()->orderBy('unit')->pluck('unit');

        return view('facility.workorders.show', compact('order', 'actions', 'materials', 'stockItems', 'warehouses', 'knownUnits'));
    }

    public function pdf(WorkOrder $order, \App\Services\WorkOrderPdfService $pdf)
    {
        $this->own($order);

        return $pdf->download($order);
    }

    public function edit(WorkOrder $order)
    {
        $this->own($order);
        if (!$order->isEditable()) {
            return redirect()->route('facility.workorders.show', $order)->with('error', __('لا يمكن تعديل الأمر في حالته الحالية'));
        }
        $order->load('items');

        return view('facility.workorders.form', ['order' => $order, 'lines' => $order->items->map(fn ($i) => ['description' => $i->description, 'recipe_id' => $i->recipe_id, 'unit' => $i->unit, 'quantity' => (float) $i->quantity])->all()] + $this->formData($this->facility(), $order));
    }

    public function update(Request $request, WorkOrder $order)
    {
        $facility = $this->facility();
        $this->own($order);
        if (!$order->isEditable()) {
            return redirect()->route('facility.workorders.show', $order)->with('error', __('لا يمكن تعديل الأمر في حالته الحالية'));
        }
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first() ?? $order->title;
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        CustomFields::validate($request, 'work_order', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);
        $data['client_id'] = $client?->id;
        $data['client_name'] = $client?->name;
        $data = array_merge(collect($data)->except('project_ref')->all(), \App\Support\FacilityProjects::parseRef($facility, $data['project_ref'] ?? null));

        DB::transaction(function () use ($order, $data, $request) {
            $order->update(collect($data)->except(['items', 'translations'])->all());
            $this->syncItems($order, $data['items']);
            \App\Support\Translations::syncFromRequest($order, $request, ['title', 'description'], 'title');
            CustomFields::save($order, $request->input('cf'));
        });

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم حفظ أمر العمل'));
    }

    public function transition(Request $request, WorkOrder $order)
    {
        $this->own($order);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(WorkOrderService::ACTIONS))],
            'note' => 'nullable|string|max:1000',
        ]);
        $this->service->transition($order, $data['action'], Auth::user(), $data['note'] ?? null);

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم تنفيذ الإجراء') . ': ' . WorkOrderService::label($data['action']));
    }

    public function material(Request $request, WorkOrder $order)
    {
        $facility = $this->facility();
        $this->own($order);
        $data = $request->validate([
            'move' => ['required', Rule::in(array_keys(WorkOrderService::MATERIAL_MOVES))],
            'description' => 'required|string|max:255',
            'unit' => 'nullable|string|max:20',
            'quantity' => 'required|numeric|gt:0|max:99999999',
            'unit_cost' => 'nullable|numeric|min:0|max:99999999',
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('facility_id', $facility->id)],
            'note' => 'nullable|string|max:500',
        ]);
        $this->service->recordMaterial($order, $data['move'], $data['description'], $data['unit'] ?? null, (float) $data['quantity'], isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, Auth::user(), $data['note'] ?? null, isset($data['unit_cost']) ? (float) $data['unit_cost'] : null);

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم تنفيذ الإجراء') . ': ' . WorkOrderService::materialLabel($data['move']));
    }

    /** Issue the recipe (BOM) materials of one item for a number of finished units. */
    public function issueRecipe(Request $request, WorkOrder $order, \App\Models\WorkOrderItem $item)
    {
        $facility = $this->facility();
        $this->own($order);
        abort_unless($item->work_order_id === $order->id, 404);
        abort_unless($item->recipe?->facility_id === $facility->id, 422, __('البند بلا وصفة إنتاج'));

        $data = $request->validate([
            'units' => 'required|numeric|gt:0|max:99999999',
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('facility_id', $facility->id)],
        ]);

        $warehouseId = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
        foreach ($item->recipe->items as $material) {
            // price the issue at the stock's average cost so the movement values and
            // the project cost entry are real, not zeros
            $unitCost = \App\Services\WorkOrderService::averageStockCost($facility->id, $material->description, $material->unit);
            $this->service->recordMaterial($order, 'issue', $material->description, $material->unit,
                round((float) $material->quantity * (float) $data['units'], 3), $warehouseId, Auth::user(), __('صرف بالوصفة') . ' — ' . $item->description, $unitCost);
        }

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم صرف مواد الوصفة'));
    }

    public function production(Request $request, WorkOrder $order)
    {
        $this->own($order);
        $data = $request->validate([
            'item_id' => 'required|integer',
            'quantity' => 'required|numeric|gt:0|max:99999999',
            'note' => 'nullable|string|max:500',
        ]);
        $this->service->logProduction($order, (int) $data['item_id'], (float) $data['quantity'], Auth::user(), $data['note'] ?? null);

        return redirect()->route('facility.workorders.show', $order)->with('success', __('تم تسجيل الكمية المنتجة'));
    }

    public function destroy(WorkOrder $order)
    {
        $this->own($order);
        if ($order->status !== 'draft') {
            return back()->withErrors(__('تحذف المسودات فقط'));
        }
        $order->delete();

        return redirect()->route('facility.workorders.index')->with('success', __('تم حذف المسودة'));
    }
}

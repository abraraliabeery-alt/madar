<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DeliveryNote;
use App\Models\WorkOrder;
use App\Services\DeliveryNoteService;
use App\Support\CustomFields;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Delivery notes of produced goods to clients (activity: manufacturing). */
class FacilityDeliveryController extends Controller
{
    public function __construct(private DeliveryNoteService $service)
    {
    }

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(DeliveryNote $note): DeliveryNote
    {
        abort_unless((int) $note->facility_id === (int) $this->facility()->id, 404);

        return $note;
    }

    private function rules($facility): array
    {
        return [
            'work_order_id' => ['nullable', Rule::exists('work_orders', 'id')->where('facility_id', $facility->id)],
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'client_name' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:1000',
            'driver_name' => 'nullable|string|max:255',
            'vehicle_no' => 'nullable|string|max:40',
            'items' => 'required|array|min:1|max:200',
            'items.*.work_order_item_id' => 'nullable|integer',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999',
        ];
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $cfFields = CustomFields::fields('delivery_note', $facility->id);

        $query = DeliveryNote::where('facility_id', $facility->id)->with(['workOrder', 'items'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%' . $request->search . '%')
                ->orWhere('client_name', 'like', '%' . $request->search . '%')));

        $notes = $query->latest('id')->paginate(15)->withQueryString();
        $counts = DeliveryNote::where('facility_id', $facility->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('facility.deliveries.index', compact('notes', 'counts', 'cfFields'));
    }

    public function create(Request $request)
    {
        $facility = $this->facility();
        $note = new DeliveryNote();
        // from a completed work order the items and client are prefilled
        $order = $request->filled('work_order') ? WorkOrder::where('facility_id', $facility->id)->find($request->work_order) : null;
        $lines = [['description' => '', 'unit' => '', 'quantity' => 1]];
        if ($order) {
            $note->fill(['work_order_id' => $order->id, 'client_id' => $order->client_id, 'client_name' => $order->client_name]);
            $lines = $order->items->filter(fn ($i) => $i->remainingDeliverable() > 0)
                ->map(fn ($i) => ['work_order_item_id' => $i->id, 'description' => $i->description, 'unit' => $i->unit, 'quantity' => $i->remainingDeliverable()])->values()->all() ?: $lines;
        }
        $workOrders = WorkOrder::where('facility_id', $facility->id)->whereIn('status', ['in_production', 'quality_check', 'completed', 'delivered'])->latest('id')->get(['id', 'number', 'title', 'client_id', 'client_name']);
        $clients = \App\Support\FacilityClients::options($facility);

        return view('facility.deliveries.form', compact('note', 'lines', 'workOrders', 'clients'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);
        $data['client_id'] = $client?->id;
        $data['client_name'] = $client?->name;
        if ($client && empty($data['client_phone'])) {
            $data['client_phone'] = $client->phone;
        }
        $this->service->checkItems($data['items'], $facility->id, isset($data['work_order_id']) ? (int) $data['work_order_id'] : null);
        CustomFields::validate($request, 'delivery_note', $facility->id);

        $note = DB::transaction(function () use ($data, $facility, $request) {
            $note = DeliveryNote::create(array_merge(collect($data)->except('items')->all(), [
                'facility_id' => $facility->id,
                'number' => DocumentNumber::next($facility->id, 'delivery_notes', 'number', 'DN'),
                'created_by' => Auth::id(),
                'status' => 'draft',
            ]));
            foreach (array_values($data['items']) as $i => $item) {
                $note->items()->create(['work_order_item_id' => $item['work_order_item_id'] ?? null, 'description' => $item['description'], 'unit' => $item['unit'] ?? null, 'quantity' => $item['quantity'], 'sort' => $i]);
            }
            $note->events()->create(['action' => 'created', 'from_status' => null, 'to_status' => 'draft', 'user_id' => Auth::id()]);
            CustomFields::save($note, $request->input('cf'));

            return $note;
        });

        return redirect()->route('facility.deliveries.show', $note)->with('success', __('تم إنشاء إذن التسليم'));
    }

    public function show(DeliveryNote $note)
    {
        $this->own($note);
        $note->load(['items.workOrderItem', 'events.user', 'workOrder', 'creator']);
        $actions = $this->service->available($note, Auth::user());

        return view('facility.deliveries.show', compact('note', 'actions'));
    }

    public function transition(Request $request, DeliveryNote $note)
    {
        $this->own($note);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(DeliveryNoteService::ACTIONS))],
            'received_by' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:1000',
        ]);
        $this->service->transition($note, $data['action'], Auth::user(), $data['received_by'] ?? null, $data['note'] ?? null);

        return redirect()->route('facility.deliveries.show', $note)->with('success', __('تم تنفيذ الإجراء') . ': ' . DeliveryNoteService::label($data['action']));
    }

    public function destroy(DeliveryNote $note)
    {
        $this->own($note);
        if ($note->status !== 'draft') {
            return back()->withErrors(__('تحذف المسودات فقط'));
        }
        $note->delete();

        return redirect()->route('facility.deliveries.index')->with('success', __('تم حذف المسودة'));
    }
}

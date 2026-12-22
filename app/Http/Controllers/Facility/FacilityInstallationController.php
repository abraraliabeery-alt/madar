<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\InstallationOrder;
use App\Models\WorkOrder;
use App\Services\InstallationOrderService;
use App\Support\CustomFields;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Installation orders at client sites (activity: manufacturing). */
class FacilityInstallationController extends Controller
{
    public function __construct(private InstallationOrderService $service)
    {
    }

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(InstallationOrder $order): InstallationOrder
    {
        abort_unless((int) $order->facility_id === (int) $this->facility()->id, 404);

        return $order;
    }

    private function rules($facility): array
    {
        return \App\Support\Translations::rules(['title', 'description']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'work_order_id' => ['nullable', Rule::exists('work_orders', 'id')->where('facility_id', $facility->id)],
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'client_name' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:40',
            'site_address' => 'nullable|string|max:1000',
            'project_ref' => ['nullable', 'regex:/^(p|r):\d+$/'],
            'assigned_to' => ['nullable', Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
            'scheduled_date' => 'nullable|date',
        ];
    }

    private function formData($facility, ?InstallationOrder $order = null): array
    {
        return [
            'workOrders' => WorkOrder::where('facility_id', $facility->id)->whereIn('status', ['completed', 'delivered'])->latest('id')->get(['id', 'number', 'title', 'client_id', 'client_name']),
            'clients' => \App\Support\FacilityClients::options($facility),
            'projects' => \App\Support\FacilityProjects::forClient($facility, $order?->facilityClient),
            'team' => \App\Models\Employee::where('facility_id', $facility->id)->where('status', 'active')
                ->whereNotNull('user_id')->with('user:id,name')->get(),
        ];
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $cfFields = CustomFields::fields('installation_order', $facility->id);

        $query = InstallationOrder::where('facility_id', $facility->id)->with(['assignee', 'workOrder'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%' . $request->search . '%')
                ->orWhere('title', 'like', '%' . $request->search . '%')
                ->orWhere('client_name', 'like', '%' . $request->search . '%')));

        $orders = $query->latest('id')->paginate(15)->withQueryString();
        $counts = InstallationOrder::where('facility_id', $facility->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('facility.installations.index', compact('orders', 'counts', 'cfFields'));
    }

    public function create()
    {
        return view('facility.installations.form', ['order' => new InstallationOrder()] + $this->formData($this->facility(), new InstallationOrder()));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['title'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['title' => __('validation.required', ['attribute' => __('validation.attributes.title')])]);
        }
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        CustomFields::validate($request, 'installation_order', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);
        $data['client_id'] = $client?->id;
        $data['client_name'] = $client?->name;
        if ($client && empty($data['client_phone'])) {
            $data['client_phone'] = $client->phone;
        }
        $data = array_merge(collect($data)->except('project_ref')->all(), \App\Support\FacilityProjects::parseRef($facility, $data['project_ref'] ?? null));

        $order = DB::transaction(function () use ($data, $facility, $request) {
            $order = InstallationOrder::create(array_merge(collect($data)->except('translations')->all(), [
                'facility_id' => $facility->id,
                'number' => DocumentNumber::next($facility->id, 'installation_orders', 'number', 'INS'),
                'requested_by' => Auth::id(),
                'status' => 'draft',
            ]));
            \App\Support\Translations::syncFromRequest($order, $request, ['title', 'description'], 'title');
            $order->events()->create(['action' => 'created', 'from_status' => null, 'to_status' => 'draft', 'user_id' => Auth::id()]);
            CustomFields::save($order, $request->input('cf'));

            return $order;
        });

        return redirect()->route('facility.installations.show', $order)->with('success', __('تم إنشاء أمر التركيب'));
    }

    public function show(InstallationOrder $order)
    {
        $this->own($order);
        $order->load(['events.user', 'workOrder', 'project.translations', 'reProject', 'assignee', 'requester']);
        $actions = $this->service->available($order, Auth::user());

        return view('facility.installations.show', compact('order', 'actions'));
    }

    public function edit(InstallationOrder $order)
    {
        $this->own($order);
        if (!$order->isEditable()) {
            return redirect()->route('facility.installations.show', $order)->with('error', __('لا يمكن تعديل أمر التركيب في حالته الحالية'));
        }

        return view('facility.installations.form', ['order' => $order] + $this->formData($this->facility(), $order));
    }

    public function update(Request $request, InstallationOrder $order)
    {
        $facility = $this->facility();
        $this->own($order);
        if (!$order->isEditable()) {
            return redirect()->route('facility.installations.show', $order)->with('error', __('لا يمكن تعديل أمر التركيب في حالته الحالية'));
        }
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first() ?? $order->title;
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['title'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['title' => __('validation.required', ['attribute' => __('validation.attributes.title')])]);
        }
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        CustomFields::validate($request, 'installation_order', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);
        $data['client_id'] = $client?->id;
        $data['client_name'] = $client?->name;
        if ($client && empty($data['client_phone'])) {
            $data['client_phone'] = $client->phone;
        }
        $data = array_merge(collect($data)->except('project_ref')->all(), \App\Support\FacilityProjects::parseRef($facility, $data['project_ref'] ?? null));

        DB::transaction(function () use ($order, $data, $request) {
            $order->update(collect($data)->except('translations')->all());
            \App\Support\Translations::syncFromRequest($order, $request, ['title', 'description'], 'title');
            CustomFields::save($order, $request->input('cf'));
        });

        return redirect()->route('facility.installations.show', $order)->with('success', __('تم حفظ أمر التركيب'));
    }

    public function transition(Request $request, InstallationOrder $order)
    {
        $this->own($order);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(InstallationOrderService::ACTIONS))],
            'note' => 'nullable|string|max:1000',
        ]);
        $this->service->transition($order, $data['action'], Auth::user(), $data['note'] ?? null);

        return redirect()->route('facility.installations.show', $order)->with('success', __('تم تنفيذ الإجراء') . ': ' . InstallationOrderService::label($data['action']));
    }

    public function destroy(InstallationOrder $order)
    {
        $this->own($order);
        if ($order->status !== 'draft') {
            return back()->withErrors(__('تحذف المسودات فقط'));
        }
        $order->delete();

        return redirect()->route('facility.installations.index')->with('success', __('تم حذف المسودة'));
    }
}

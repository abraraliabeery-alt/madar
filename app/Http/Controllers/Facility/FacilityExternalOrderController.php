<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ExternalWorkOrder;
use App\Models\Facility;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * External manufacturing: the company orders production from another facility on
 * the platform (المصنع الخارجي). One shared document both sides see — the
 * requester sends/tracks it, the partner factory accepts and produces it.
 */
class FacilityExternalOrderController extends Controller
{
    private function facility()
    {
        $facility = Auth::user()->facilities()->first();
        abort_unless($facility, 404);

        return $facility;
    }

    private function guard(string $perm): void
    {
        abort_unless(FacilityAccess::can(Auth::user(), $perm), 403);
    }

    public function index(Request $request)
    {
        $this->guard('workorders.view');
        $facility = $this->facility();
        $tab = $request->input('tab', 'inbox');

        $incoming = ExternalWorkOrder::where('partner_facility_id', $facility->id)
            ->when($tab === 'inbox', fn ($q) => $q->with('requester')->latest('id')->paginate(15, ['*'], 'inbox'));
        $outgoing = ExternalWorkOrder::where('requester_facility_id', $facility->id)
            ->when($tab === 'outbox', fn ($q) => $q->with('partner')->latest('id')->paginate(15, ['*'], 'outbox'));
        $newCount = ExternalWorkOrder::where('partner_facility_id', $facility->id)->where('status', 'sent')->count();

        return view('facility.external_orders.index', compact('incoming', 'outgoing', 'tab', 'newCount'));
    }

    public function create(Request $request)
    {
        $this->guard('workorders.edit');
        $facility = $this->facility();

        return view('facility.external_orders.form', [
            'order' => new ExternalWorkOrder(),
            'lines' => [['description' => '', 'unit' => '', 'quantity' => 1]],
            // only factories: a company without the manufacturing activity cannot open the order
            'partners' => Facility::where('id', '!=', $facility->id)->whereHas('activities', fn ($q) => $q->where('business_activities.code', 'manufacturing')->where('business_activities.is_active', true))->orderBy('name')->get(['id', 'name']),
            'clients' => \App\Support\FacilityClients::options($facility),
            'projects' => \App\Support\FacilityProjects::forClient($facility, null),
        ]);
    }

    public function store(Request $request)
    {
        $this->guard('workorders.edit');
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['title', 'description']), [
            'partner_facility_id' => ['required', Rule::exists('facilities', 'id'), Rule::notIn([$facility->id]),
                fn ($attr, $id, $fail) => Facility::find($id)?->hasActivity('manufacturing') ? null : $fail(__('هذه المنشأة لا تعمل في التصنيع على المنصة'))],
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'agreed_total' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'project_ref' => ['nullable', 'regex:/^(p|r):\d+$/'],
            'items' => 'required|array|min:1|max:200',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999',
        ]));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();

        $client = Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null);
        $refs = \App\Support\FacilityProjects::parseRef($facility, $data['project_ref'] ?? null);

        // numbered per requester (the table is shared between two facilities)
        $seq = ExternalWorkOrder::where('requester_facility_id', $facility->id)->max('id') + 1;

        $order = ExternalWorkOrder::create([
            'requester_facility_id' => $facility->id,
            'partner_facility_id' => $data['partner_facility_id'],
            'number' => 'XWO-' . now()->year . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'items' => array_map(fn ($i) => [
                'description' => $i['description'],
                'unit' => $i['unit'] ?? null,
                'quantity' => (float) $i['quantity'],
            ], $data['items']),
            'agreed_total' => $data['agreed_total'] ?? null,
            'status' => 'sent',
            'product_id' => $refs['product_id'],
            'client_id' => $client?->id,
            'client_name' => $client?->name,
            'due_date' => $data['due_date'] ?? null,
            'created_by' => Auth::id(),
        ]);
        \App\Support\Translations::syncFromRequest($order, $request, ['title', 'description'], 'title');

        return redirect()->route('facility.external-orders.show', $order)->with('success', __('أرسل طلب التصنيع للمصنع الشريك'));
    }

    public function show(ExternalWorkOrder $externalOrder)
    {
        $this->guard('workorders.view');
        $facility = $this->facility();
        abort_unless($externalOrder->isRequester($facility->id) || $externalOrder->isPartner($facility->id), 404);
        $externalOrder->load(['requester', 'partner', 'project.translations', 'facilityClient']);

        return view('facility.external_orders.show', ['order' => $externalOrder, 'facility' => $facility]);
    }

    /** Partner: accept or reject an incoming order. */
    public function respond(Request $request, ExternalWorkOrder $externalOrder)
    {
        $this->guard('workorders.factory');
        $facility = $this->facility();
        abort_unless($externalOrder->isPartner($facility->id) && $externalOrder->status === 'sent', 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'partner_note' => 'nullable|string|max:1000',
        ]);

        $externalOrder->update([
            'status' => $data['decision'] === 'accept' ? 'accepted' : 'rejected',
            'partner_note' => $data['partner_note'] ?? null,
            'responded_at' => now(),
        ]);

        return redirect()->route('facility.external-orders.show', $externalOrder)->with('success', __('تم تنفيذ الإجراء'));
    }

    /** Partner: move the order along the production flow. */
    public function advance(ExternalWorkOrder $externalOrder)
    {
        $this->guard('workorders.factory');
        $facility = $this->facility();
        abort_unless($externalOrder->isPartner($facility->id), 404);
        $next = ExternalWorkOrder::PARTNER_FLOW[$externalOrder->status] ?? null;
        abort_unless($next, 422, __('لا يمكن تقديم الطلب في حالته الحالية'));

        $externalOrder->update(['status' => $next]);

        return redirect()->route('facility.external-orders.show', $externalOrder)->with('success', __('تم تنفيذ الإجراء'));
    }

    /** Requester: confirm receipt of a ready order — the agreed cost lands on the project. */
    public function receive(ExternalWorkOrder $externalOrder)
    {
        $this->guard('workorders.edit');
        $facility = $this->facility();
        abort_unless($externalOrder->isRequester($facility->id) && $externalOrder->status === 'ready', 404);

        DB::transaction(function () use ($externalOrder) {
            $externalOrder->update(['status' => 'delivered', 'delivered_at' => now()]);
            if ($externalOrder->product_id && (float) $externalOrder->agreed_total > 0) {
                $project = \App\Models\Product::where('facility_id', $externalOrder->requester_facility_id)->find($externalOrder->product_id);
                if ($project) {
                    app(\App\Services\ProjectCostService::class)->record($project, [
                        'cost_type' => 'subcontract',
                        'kind' => 'direct',
                        'amount' => (float) $externalOrder->agreed_total,
                        'description' => __('تصنيع خارجي') . ' — ' . $externalOrder->number . ' (' . $externalOrder->title . ')',
                        'source_type' => 'external_work_order',
                        'source_id' => $externalOrder->id,
                    ]);
                }
            }
        });

        return redirect()->route('facility.external-orders.show', $externalOrder)->with('success', __('تم تأكيد الاستلام'));
    }

    /** Requester: cancel while the partner has not started. */
    public function cancel(ExternalWorkOrder $externalOrder)
    {
        $this->guard('workorders.edit');
        $facility = $this->facility();
        abort_unless($externalOrder->isRequester($facility->id), 404);
        abort_unless(in_array($externalOrder->status, ['sent', 'accepted'], true), 422, __('لا يمكن الإلغاء بعد بدء الإنتاج'));

        $externalOrder->update(['status' => 'cancelled']);

        return redirect()->route('facility.external-orders.index', ['tab' => 'outbox'])->with('success', __('ألغي طلب التصنيع'));
    }
}

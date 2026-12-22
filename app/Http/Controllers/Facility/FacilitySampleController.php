<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\SampleOrder;
use App\Services\SampleOrderService;
use App\Support\CustomFields;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Sample requests made by the company's own factory (activity: manufacturing). */
class FacilitySampleController extends Controller
{
    public function __construct(private SampleOrderService $service)
    {
    }

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(SampleOrder $sample): SampleOrder
    {
        abort_unless((int) $sample->facility_id === (int) $this->facility()->id, 404);

        return $sample;
    }

    private function rules($facility): array
    {
        return \App\Support\Translations::rules(['title', 'description']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'client_name' => 'nullable|string|max:255',
            'lead_id' => ['nullable', Rule::exists('leads', 'id')->where('facility_id', $facility->id)],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('facility_id', $facility->id)],
            'assigned_to' => ['nullable', Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
            'due_date' => 'nullable|date',
            'is_free' => 'sometimes|boolean',
            // Paid samples need a price; free ones carry none
            'cost' => 'exclude_if:is_free,1|nullable|required_if:is_free,0|numeric|min:0.01|max:999999999',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_image' => 'nullable|boolean',
        ];
    }

    private function assertClient(Request $request): void
    {
        if (!$request->filled('client_id') && !$request->filled('lead_id') && !$request->filled('client_name')) {
            throw ValidationException::withMessages(['client_id' => __('اختر العميل')]);
        }
    }

    /** عميل العينة: من السجل مباشرة، وإلا يسجل تلقائيا باسم العميل المحتمل. */
    private function clientFor($facility, array $data): ?\App\Models\Client
    {
        $leadName = isset($data['lead_id']) ? \App\Models\Lead::where('facility_id', $facility->id)->find($data['lead_id'])?->name : null;

        return \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? $leadName);
    }

    /**
     * Cost controls: only someone who may approve sample costs can mark a sample free (that skips finance),
     * and once a sample was invoiced its cost and "free" flag can no longer change.
     */
    private function assertCostChange(Request $request, ?SampleOrder $sample, array $data): void
    {
        $free = $request->boolean('is_free');
        $cost = $free ? 0.0 : round((float) ($data['cost'] ?? 0), 2);
        $changesFree = $free && (!$sample || !$sample->is_free);
        if ($changesFree && !\App\Support\FacilityAccess::can(Auth::user(), 'samples.finance')) {
            throw ValidationException::withMessages(['is_free' => __('جعل العينة مجانية يحتاج صلاحية اعتماد تكلفة العينات')]);
        }
        if ($sample?->invoice_id && ($free !== (bool) $sample->is_free || $cost !== round((float) $sample->cost, 2))) {
            throw ValidationException::withMessages(['cost' => __('صدرت فاتورة لهذه العينة، فلا يمكن تغيير تكلفتها')]);
        }
    }

    private function formData($facility): array
    {
        return [
            'leads' => $facility->leads()->orderBy('name')->get(['id', 'name']),
            'clients' => \App\Support\FacilityClients::options($facility),
            'projects' => $facility->products()->with('translations')->get(),
            'team' => $facility->users()->orderBy('name')->get(['users.id', 'users.name']),
        ];
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $cfFields = CustomFields::fields('sample_order', $facility->id);

        $query = SampleOrder::where('facility_id', $facility->id)->with(['assignee'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%' . $request->search . '%')
                ->orWhere('title', 'like', '%' . $request->search . '%')
                ->orWhere('client_name', 'like', '%' . $request->search . '%')));
        CustomFields::applyFilters($query, 'sample_order', $cfFields, (array) $request->input('cff'));

        $samples = $query->latest('id')->paginate(15)->withQueryString();
        $counts = SampleOrder::where('facility_id', $facility->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = CustomFields::valuesForMany('sample_order', $samples->pluck('id'), $facility->id);

        return view('facility.samples.index', compact('samples', 'counts', 'cfFields', 'cfColumns', 'cfValues'));
    }

    public function create()
    {
        return view('facility.samples.form', ['sample' => new SampleOrder(['is_free' => false])] + $this->formData($this->facility()));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility), ['cost.required_if' => __('اكتب سعر العينة المدفوعة')]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $this->assertClient($request);
        $this->assertCostChange($request, null, $data);
        CustomFields::validate($request, 'sample_order', $facility->id);

        $client = $this->clientFor($facility, $data);

        $sample = DB::transaction(function () use ($data, $facility, $client, $request) {
            unset($data['client_id'], $data['image'], $data['remove_image'], $data['translations']);
            $sample = SampleOrder::create(array_merge($data, [
                'client_id' => $client?->id,
                'client_name' => $client?->name,
                'client_phone' => $client?->phone,
                'facility_id' => $facility->id,
                'number' => DocumentNumber::next($facility->id, 'sample_orders', 'number', 'SMP'),
                'requested_by' => Auth::id(),
                'is_free' => $request->boolean('is_free'),
                'cost' => $request->boolean('is_free') ? 0 : ($data['cost'] ?? 0),
                'status' => 'draft',
            ]));
            $sample->events()->create(['action' => 'created', 'from_status' => null, 'to_status' => 'draft', 'user_id' => Auth::id()]);
            \App\Support\Translations::syncFromRequest($sample, $request, ['title', 'description'], 'title');
            CustomFields::save($sample, $request->input('cf'));

            return $sample;
        });
        if ($request->hasFile('image')) {
            $sample->storeImage($request->file('image'));
        }

        return redirect()->route('facility.samples.show', $sample)->with('success', __('تم إنشاء طلب العينة'));
    }

    public function show(SampleOrder $sample)
    {
        $this->own($sample);
        $sample->load(['events.user', 'lead', 'project.translations', 'assignee', 'requester']);
        $actions = $this->service->available($sample, Auth::user());

        return view('facility.samples.show', compact('sample', 'actions'));
    }

    public function edit(SampleOrder $sample)
    {
        $this->own($sample);
        if (!$sample->isEditable()) {
            return redirect()->route('facility.samples.show', $sample)->with('error', __('لا يمكن تعديل العينة في حالتها الحالية'));
        }

        return view('facility.samples.form', ['sample' => $sample] + $this->formData($this->facility()));
    }

    public function update(Request $request, SampleOrder $sample)
    {
        $facility = $this->facility();
        $this->own($sample);
        if (!$sample->isEditable()) {
            return redirect()->route('facility.samples.show', $sample)->with('error', __('لا يمكن تعديل العينة في حالتها الحالية'));
        }
        $data = $request->validate($this->rules($facility), ['cost.required_if' => __('اكتب سعر العينة المدفوعة')]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first() ?? $sample->title;
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $this->assertClient($request);
        $this->assertCostChange($request, $sample, $data);
        CustomFields::validate($request, 'sample_order', $facility->id);

        $client = $this->clientFor($facility, $data);

        DB::transaction(function () use ($sample, $data, $client, $request) {
            $free = $request->boolean('is_free');
            unset($data['client_id'], $data['image'], $data['remove_image'], $data['translations']);
            $sample->update(array_merge($data, [
                'client_id' => $client?->id,
                'client_name' => $client?->name,
                'client_phone' => $client?->phone,
                'is_free' => $free,
                'cost' => $free ? 0 : ($data['cost'] ?? 0),
            ]));
            \App\Support\Translations::syncFromRequest($sample, $request, ['title', 'description'], 'title');
            CustomFields::save($sample, $request->input('cf'));
        });
        if ($request->hasFile('image')) {
            $sample->storeImage($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $sample->deleteImage();
        }

        return redirect()->route('facility.samples.show', $sample)->with('success', __('تم حفظ طلب العينة'));
    }

    public function transition(Request $request, SampleOrder $sample)
    {
        $this->own($sample);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(SampleOrderService::ACTIONS))],
            'note' => 'nullable|string|max:1000',
        ]);
        $this->service->transition($sample, $data['action'], Auth::user(), $data['note'] ?? null);

        return redirect()->route('facility.samples.show', $sample)->with('success', __('تم تنفيذ الإجراء') . ': ' . SampleOrderService::label($data['action']));
    }

    public function destroy(SampleOrder $sample)
    {
        $this->own($sample);
        if ($sample->status !== 'draft') {
            return back()->withErrors(__('تحذف المسودات فقط'));
        }
        $sample->deleteImage();
        $sample->delete();

        return redirect()->route('facility.samples.index')->with('success', __('تم حذف المسودة'));
    }
}

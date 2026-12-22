<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\MaintenanceRequest;
use App\Models\Tenant;

class FacilityMaintenanceController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function formLists($facility): array
    {
        $products = $facility->products()->with('translations')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->getTranslatedTitle() ?: ('#' . $p->id)]);

        $tenants = Tenant::where('facility_id', $facility->id)->with('translations')->get()
            ->mapWithKeys(fn ($t) => [$t->id => $t->getTranslatedName() ?: ('#' . $t->id)]);

        $users = $facility->staff()->pluck('users.name', 'users.id');

        // Handed-over development units: who bought them and whether the developer's warranty still covers them
        $warranties = \App\Support\DevelopmentUnits::warranties($facility->id);

        return compact('products', 'tenants', 'users', 'warranties');
    }

    private function rules(int $facilityId): array
    {
        return \App\Support\Translations::rules(['title', 'description']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'product_id' => ['nullable', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $facilityId)],
            'tenant_id' => ['nullable', \Illuminate\Validation\Rule::exists('tenants', 'id')->where('facility_id', $facilityId)],
            'warranty_scope' => 'nullable|in:' . implode(',', MaintenanceRequest::WARRANTY_SCOPES),
            'type' => 'required|in:' . implode(',', MaintenanceRequest::TYPES),
            'priority' => 'required|in:' . implode(',', MaintenanceRequest::PRIORITIES),
            'assigned_to' => 'nullable|exists:users,id',
            'scheduled_at' => 'nullable|date',
            'cost' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'status' => 'nullable|in:open,in_progress,completed,cancelled',
        ];
    }

    /**
     * A request on a handed-over development unit is tied to the buyer's sale contract. Its warranty scope is what the
     * user chose, or by default the warranty that still covers the unit (finishes first, then structure, else none).
     */
    private function linkSale(int $facilityId, array $data): array
    {
        $w = !empty($data['product_id']) ? (\App\Support\DevelopmentUnits::warranties($facilityId)[(int) $data['product_id']] ?? null) : null;
        if (!$w) {
            return ['re_sale_id' => null, 'warranty_scope' => null] + $data;
        }
        $data['re_sale_id'] = $w['sale_id'];
        $data['warranty_scope'] = ($data['warranty_scope'] ?? null) ?: ($w['finishes_covered'] ? 'finishes' : ($w['structure_covered'] ? 'structure' : 'none'));

        return $data;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();

        $requests = MaintenanceRequest::where('facility_id', $facility->id)
            ->with(['product.translations', 'assignee', 'tenant.translations', 'sale'])
            ->when($request->filled('search'), fn ($q) => $q->where('title', 'like', '%' . $request->search . '%'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->priority))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('facility.maintenance.index', compact('requests'));
    }

    public function create()
    {
        $maintenance = new MaintenanceRequest();
        return view('facility.maintenance.create', array_merge(
            compact('maintenance'),
            $this->formLists($this->facility())
        ));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility->id));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data = $this->linkSale($facility->id, $data);

        $mr = MaintenanceRequest::create(collect($data)->except('translations')->all() + [
            'facility_id' => $facility->id,
            'created_by' => Auth::id(),
            'status' => $data['status'] ?? 'open',
        ]);
        \App\Support\Translations::syncFromRequest($mr, $request, ['title', 'description'], 'title');

        return redirect()->route('facility.maintenance.index')->with('success', __('تم إنشاء طلب الصيانة بنجاح'));
    }

    public function edit(MaintenanceRequest $maintenance)
    {
        $facility = $this->facility();
        abort_unless($maintenance->facility_id === $facility->id, 404);

        return view('facility.maintenance.edit', array_merge(
            compact('maintenance'),
            $this->formLists($facility)
        ));
    }

    public function update(Request $request, MaintenanceRequest $maintenance)
    {
        $facility = $this->facility();
        abort_unless($maintenance->facility_id === $facility->id, 404);
        $data = $request->validate($this->rules($facility->id));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first() ?? $maintenance->title;
        $data = $this->linkSale($facility->id, $data);

        $maintenance->update(collect($data)->except('translations')->all());
        \App\Support\Translations::syncFromRequest($maintenance, $request, ['title', 'description'], 'title');

        return redirect()->route('facility.maintenance.index')->with('success', __('تم تحديث طلب الصيانة بنجاح'));
    }

    public function destroy(MaintenanceRequest $maintenance)
    {
        $facility = $this->facility();
        abort_unless($maintenance->facility_id === $facility->id, 404);
        $maintenance->delete();

        return redirect()->route('facility.maintenance.index')->with('success', __('تم حذف طلب الصيانة بنجاح'));
    }

    public function updateStatus(Request $request, MaintenanceRequest $maintenance)
    {
        $facility = $this->facility();
        abort_unless($maintenance->facility_id === $facility->id, 404);

        $request->validate(['status' => 'required|in:open,in_progress,completed,cancelled']);
        $maintenance->update([
            'status' => $request->status,
            'completed_at' => $request->status === 'completed' ? now() : null,
        ]);

        return back()->with('success', __('تم تحديث حالة الطلب'));
    }
}

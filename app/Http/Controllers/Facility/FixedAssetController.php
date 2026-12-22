<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Models\Equipment;
use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** سجل الأصول الثابتة: التسجيل، الإهلاك الشهري، الاستبعاد، وتقرير السجل. */
class FixedAssetController extends Controller
{
    public function __construct(private FixedAssetService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function own(FixedAsset $asset): FixedAsset
    {
        abort_unless((int) $asset->facility_id === (int) $this->facility()->id, 404);

        return $asset;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $categories = $this->svc->ensureCategories($facility->id);
        $report = $this->svc->register_report($facility->id, $request->as_of);
        $costCenters = CostCenter::where('facility_id', $facility->id)->where('is_active', true)->with('translations')->orderBy('code')->get();
        $equipment = Equipment::where('facility_id', $facility->id)->whereNull('fixed_asset_id')->where('ownership', 'owned')->with('translations')->get();

        return view('facility.accounting.fixed-assets.index', compact('categories', 'report', 'costCenters', 'equipment'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'asset_category_id' => ['required', Rule::exists('asset_categories', 'id')->where('facility_id', $facility->id)],
            'acquisition_date' => 'required|date',
            'cost' => 'required|numeric|min:0.01',
            'residual_value' => 'nullable|numeric|min:0',
            'useful_life_months' => 'nullable|integer|min:0|max:1200',
            'method' => 'nullable|in:straight_line,declining_balance',
            'opening_accumulated' => 'nullable|numeric|min:0',
            'serial_number' => 'nullable|string|max:100',
            'cost_center_id' => ['nullable', Rule::exists('cost_centers', 'id')->where('facility_id', $facility->id)],
            'equipment_id' => ['nullable', Rule::exists('equipment', 'id')->where('facility_id', $facility->id)],
            'funding_account' => 'required|in:2100,1200,1100,none',
            'notes' => 'nullable|string|max:1000',
        ]));
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();
        \App\Support\CustomFields::validate($request, 'fixed_asset', $facility->id);
        try {
            $asset = \Illuminate\Support\Facades\DB::transaction(function () use ($facility, $data, $request) {
                $asset = $this->svc->register($facility->id, $data);
                if ($request->has('translations')) {
                    \App\Support\Translations::sync($asset, $request->input('translations'), ['name']);
                }
                \App\Support\CustomFields::save($asset, $request->input('cf'));

                return $asset;
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.fixed-assets.show', $asset)->with('success', __('تم تسجيل الأصل') . ' ' . $asset->asset_number);
    }

    public function show(FixedAsset $asset)
    {
        $this->own($asset)->load(['category.translations', 'translations', 'depreciations', 'equipment.translations', 'costCenter.translations']);

        return view('facility.accounting.fixed-assets.show', compact('asset'));
    }

    public function depreciate(Request $request)
    {
        $data = $request->validate(['period' => 'required|date_format:Y-m']);
        try {
            $journals = $this->svc->runDepreciation($this->facility()->id, $data['period']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $journals ? __('تم ترحيل الإهلاك') . ' (' . count($journals) . ' ' . __('قيد') . ')' : __('لا يوجد إهلاك مستحق لهذه الفترة'));
    }

    public function dispose(Request $request, FixedAsset $asset)
    {
        $this->own($asset);
        $data = $request->validate([
            'date' => 'required|date',
            'proceeds' => 'required|numeric|min:0',
            'proceeds_account' => 'required|in:1200,1100,1300',
            'vat' => 'nullable|boolean',
        ]);
        try {
            $asset = $this->svc->dispose($asset, $data['date'], (float) $data['proceeds'], $data['proceeds_account'], (bool) ($data['vat'] ?? false));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('تم استبعاد الأصل') . ' — ' . ((float) $asset->disposal_gain_loss >= 0 ? __('ربح') : __('خسارة')) . ' ' . number_format(abs((float) $asset->disposal_gain_loss), 2));
    }

    public function updateCategory(Request $request, AssetCategory $category)
    {
        abort_unless((int) $category->facility_id === (int) $this->facility()->id, 404);
        $data = $request->validate([
            'useful_life_months' => 'required|integer|min:0|max:1200',
            'method' => 'required|in:straight_line,declining_balance',
            'residual_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $category->update($data + ['residual_percent' => $data['residual_percent'] ?? 0]);

        return back()->with('success', __('تم تحديث الفئة'));
    }
}

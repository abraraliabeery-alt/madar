<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\BoqItem;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\PurchaseOrderItem;
use App\Services\ProjectCostService;
use App\Services\RevenueRecognitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Project cost control (tab "الميزانية والتكلفة" of the commercial page): estimated cost of each
 * BOQ line, direct costs and allocations, tagging purchase lines to BOQ lines, and posting
 * revenue by percentage of completion for the project.
 */
class FacilityCostControlController extends Controller
{
    public function __construct(private ProjectCostService $costs)
    {
    }

    private function project(Product $project): Product
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($project->facility_id === $facility->id && $project->isProject(), 404);

        return $project;
    }

    private function back(Product $project, string $msg)
    {
        return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'costs'])->with('success', $msg);
    }

    public function saveBudgets(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate([
            'mode' => 'nullable|in:amount,unit',
            'budget' => 'required|array',
            'budget.*' => 'array',
            'budget.*.*' => 'nullable|numeric|min:0|max:9999999999',
        ]);
        $lines = $data['budget'];
        // "unit" mode: the figures are cost per unit of the BOQ line (e.g. materials 180 per m3)
        if (($data['mode'] ?? 'amount') === 'unit') {
            $items = BoqItem::where('product_id', $project->id)->whereIn('id', array_keys($lines))->get()->keyBy('id');
            $lines = collect($lines)->filter(fn ($v, $id) => $items->has($id))
                ->map(fn ($v, $id) => $this->costs->budgetFromUnitCosts($items->get($id), $v))->all();
        }
        $n = $this->costs->saveBudgets($project, $lines);

        return $this->back($project, __('تم حفظ الميزانية التقديرية') . ' (' . $n . ')');
    }

    public function storeCost(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(\App\Support\Translations::rules(['description']) + [
            'kind' => 'required|in:direct,allocation',
            'cost_type' => ['required', Rule::in(ProjectCostEntry::TYPES)],
            'boq_item_id' => ['nullable', 'integer', Rule::exists('boq_items', 'id')->where('product_id', $project->id)],
            'entry_date' => 'required|date|before_or_equal:today',
            'quantity' => 'nullable|numeric|min:0',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required_without:translations|nullable|string|max:500',
            'paid_from' => 'nullable|in:1100,1200,2100',
        ]);
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        try {
            $entry = $this->costs->record($project, $data);
            \App\Support\Translations::sync($entry, $request->input('translations'), ['description']);
        } catch (\DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return $this->back($project, $data['kind'] === 'allocation' ? __('تم توزيع التكلفة على البند') : __('تم تسجيل التكلفة'));
    }

    public function destroyCost(Product $project, ProjectCostEntry $cost)
    {
        $this->project($project);
        abort_unless($cost->product_id === $project->id, 404);
        abort_if($cost->source_type !== null, 422, __('هذه التكلفة مسجلة من شاشة أخرى، احذفها من هناك'));
        try {
            $this->costs->remove($cost);
        } catch (\DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->back($project, __('تم حذف التكلفة وعكس قيدها'));
    }

    /** Tag purchase order lines of this project with the BOQ line they were bought for. */
    public function tagPurchaseLines(Request $request, Product $project)
    {
        $this->project($project);
        $data = $request->validate(['lines' => 'required|array', 'lines.*' => 'nullable|integer']);
        $valid = BoqItem::where('product_id', $project->id)->pluck('id')->flip();
        $n = 0;
        PurchaseOrderItem::whereIn('id', array_keys($data['lines']))
            ->whereHas('purchaseOrder', fn ($q) => $q->where('product_id', $project->id))->get()
            ->each(function ($line) use ($data, $valid, &$n) {
                $boq = $data['lines'][$line->id] ?? null;
                $boq = $boq && $valid->has((int) $boq) ? (int) $boq : null;
                if ($line->boq_item_id !== $boq) {
                    $line->update(['boq_item_id' => $boq]);
                    $n++;
                }
            });

        return $this->back($project, __('تم ربط بنود المشتريات بجدول الكميات') . ' (' . $n . ')');
    }

    public function recognize(Request $request, Product $project, RevenueRecognitionService $svc)
    {
        $this->project($project);
        $data = $request->validate(['as_of_date' => 'required|date|before_or_equal:today', 'method' => 'nullable|in:cost,survey']);
        try {
            $run = $svc->post($project, $data['as_of_date'], $data['method'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->back($project, __('تم ترحيل الاعتراف بالإيراد') . ' — ' . number_format((float) $run->percent, 1) . '%');
    }
}

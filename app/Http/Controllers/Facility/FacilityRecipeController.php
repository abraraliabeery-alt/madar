<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ProductionRecipe;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Production recipes (BOM) of the company's factory: each recipe is the list of
 * materials one unit of a finished item consumes. Work order items link to a
 * recipe, and "issue per recipe" on the order pulls the stock automatically.
 */
class FacilityRecipeController extends Controller
{
    private function facility()
    {
        $facility = Auth::user()->facilities()->first();
        abort_unless($facility, 404);

        return $facility;
    }

    private function own(ProductionRecipe $recipe): void
    {
        abort_unless((int) $recipe->facility_id === (int) $this->facility()->id, 404);
    }

    private function guard(string $perm): void
    {
        abort_unless(FacilityAccess::can(Auth::user(), $perm), 403);
    }

    private function rules($facility): array
    {
        return \App\Support\Translations::rules(['name']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'unit' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1|max:200',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999',
        ];
    }

    private function syncItems(ProductionRecipe $recipe, array $items): void
    {
        $recipe->items()->delete();
        foreach (array_values($items) as $i => $item) {
            $recipe->items()->create([
                'description' => $item['description'],
                'unit' => $item['unit'] ?? null,
                'quantity' => $item['quantity'],
                'sort' => $i,
            ]);
        }
    }

    public function index()
    {
        $this->guard('workorders.view');
        $facility = $this->facility();
        $recipes = ProductionRecipe::where('facility_id', $facility->id)->withCount('items')->latest('id')->paginate(15);

        return view('facility.recipes.index', compact('recipes'));
    }

    public function create()
    {
        $this->guard('workorders.factory');
        return view('facility.recipes.form', [
            'recipe' => new ProductionRecipe(),
            'lines' => [['description' => '', 'unit' => '', 'quantity' => 1]],
        ]);
    }

    public function store(Request $request)
    {
        $this->guard('workorders.factory');
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();

        $recipe = DB::transaction(function () use ($data, $facility, $request) {
            $recipe = ProductionRecipe::create([
                'facility_id' => $facility->id,
                'name' => $data['name'],
                'unit' => $data['unit'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $this->syncItems($recipe, $data['items']);
            \App\Support\Translations::syncFromRequest($recipe, $request, ['name']);

            return $recipe;
        });

        return redirect()->route('facility.recipes.index')->with('success', __('تم حفظ وصفة الإنتاج'));
    }

    public function edit(ProductionRecipe $recipe)
    {
        $this->guard('workorders.factory');
        $this->own($recipe);
        $recipe->load('items');

        return view('facility.recipes.form', [
            'recipe' => $recipe,
            'lines' => $recipe->items->map(fn ($i) => ['description' => $i->description, 'unit' => $i->unit, 'quantity' => (float) $i->quantity])->all(),
        ]);
    }

    public function update(Request $request, ProductionRecipe $recipe)
    {
        $this->guard('workorders.factory');
        $this->own($recipe);
        $data = $request->validate($this->rules($this->facility()));
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first() ?? $recipe->name;

        DB::transaction(function () use ($recipe, $data, $request) {
            $recipe->update(collect($data)->except('items')->all());
            $this->syncItems($recipe, $data['items']);
            \App\Support\Translations::syncFromRequest($recipe, $request, ['name']);
        });

        return redirect()->route('facility.recipes.index')->with('success', __('تم حفظ وصفة الإنتاج'));
    }

    public function destroy(ProductionRecipe $recipe)
    {
        $this->guard('workorders.factory');
        $this->own($recipe);
        abort_if(\App\Models\WorkOrderItem::where('recipe_id', $recipe->id)->exists(), 422, __('الوصفة مستخدمة في بنود أوامر عمل'));
        $recipe->delete();

        return redirect()->route('facility.recipes.index')->with('success', __('تم حذف الوصفة'));
    }
}

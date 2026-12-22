<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\NodeLevel;
use App\Models\Product;
use App\Models\ReProject;
use App\Models\ReUnit;
use App\Services\RealEstateCatalog;
use App\Services\RealEstateService;
use App\Support\NodeFields;
use App\Support\NodeLevels;
use App\Support\ProductAttributes;
use App\Support\ProjectTree;
use App\Support\Translations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A project's tree: every node under a project (buildings, floors, units, rooms... as the company names its levels).
 * A node is a product of the company with a parent and a level; adding one works like adding a project or a product:
 * name in every language with the same translations component, then the fields of its level.
 */
class FacilityProjectTreeController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    /** The tree's top node, of this facility. A node deeper in a project opens its project's tree. */
    private function root(Product $project): Product
    {
        abort_unless((int) $project->facility_id === (int) $this->facility()->id, 404);

        return $project;
    }

    /** A node of this root's tree (the root itself included), else 404. */
    private function node(Product $root, $id): Product
    {
        $node = Product::where('facility_id', $root->facility_id)->find((int) $id);
        abort_unless($node && ProjectTree::contains($root, $node), 404);

        return $node;
    }

    public function show(Request $request, Product $project)
    {
        $root = $this->root($project);
        if (!$root->isProject() && ($top = $root->projectRoot()) && $top->id !== $root->id) {
            return redirect()->to(route('facility.project-tree.show', [$top, 'focus' => $root->id]) . '#node-' . $root->id);
        }
        $tree = ProjectTree::build($root);
        $childLevels = $this->childLevelsFor($tree['nodes']);

        // Large trees: only the top levels are rendered; deeper branches load when opened (?fragment=node id).
        if ($request->filled('fragment')) {
            $node = $tree['nodes'][$request->integer('fragment')] ?? abort(404);

            return view('facility.project-tree._children', compact('root', 'tree', 'childLevels', 'node'));
        }
        // The branch holding a linked node (?focus=id) is rendered open down to it.
        $focusPath = [];
        $focusId = $request->integer('focus');
        while ($focusId && isset($tree['nodes'][$focusId]) && !isset($focusPath[$focusId])) {
            $focusPath[$focusId] = true;
            $focusId = (int) $tree['nodes'][$focusId]->parent_id;
        }
        $above = $root->ancestors();
        $reProject = ReProject::where('product_id', $root->id)->where('facility_id', $root->facility_id)->first();
        $allLevels = NodeLevels::for((int) $root->facility_id, true);

        return view('facility.project-tree.show', compact('root', 'tree', 'childLevels', 'above', 'reProject', 'allLevels', 'focusPath'));
    }

    /** node id => levels allowed under it (one query per distinct level). */
    private function childLevelsFor($nodes): array
    {
        $byLevel = [];
        $out = [];
        foreach ($nodes as $node) {
            $level = NodeLevels::effectiveLevel($node);
            $key = $level?->id ?? 0;
            $byLevel[$key] ??= $level ? $level->allowedChildren() : collect();
            $out[$node->id] = $byLevel[$key];
        }

        return $out;
    }

    public function create(Request $request, Product $project)
    {
        $root = $this->root($project);
        $parent = $this->node($root, $request->query('parent_id', $root->id));
        $level = NodeLevel::forFacility($root->facility_id)->find($request->integer('level_id')) ?? abort(404);
        NodeLevels::assertPlacement((int) $root->facility_id, $parent, $level);
        $node = new Product(['parent_id' => $parent->id, 'level_id' => $level->id]);
        $node->setRelation('level', $level);

        return view('facility.project-tree.form', $this->formData($root, $parent, $node, $level));
    }

    public function edit(Product $project, $node)
    {
        $root = $this->root($project);
        $node = $this->node($root, $node);
        $node->load('translations', 'level.translations');
        $parent = $node->parent_id ? Product::where('facility_id', $root->facility_id)->find($node->parent_id) : null;

        return view('facility.project-tree.form', $this->formData($root, $parent, $node, $node->level));
    }

    private function formData(Product $root, ?Product $parent, Product $node, ?NodeLevel $level): array
    {
        $categoryId = $node->exists ? $node->category_id : $this->categoryFor($root, $level);
        if ($node->exists && $categoryId && (int) $categoryId === (int) RealEstateCatalog::category(RealEstateCatalog::UNIT)->id) {
            RealEstateCatalog::attributeIds(RealEstateCatalog::UNIT);
        }
        $fields = NodeFields::query((int) $root->facility_id, $categoryId, $level?->id)->get();
        $values = $node->exists ? ProductAttributes::formValues($node) : [];
        $items = $node->exists ? Translations::items($node, ['title', 'description']) : [];
        $crumbs = $parent ? ProjectTree::breadcrumb($parent, $root) : collect();

        return compact('root', 'parent', 'node', 'level', 'fields', 'values', 'items', 'crumbs');
    }

    /** Units of a development project take the unit category (its fields: area, price, type); other nodes need none. */
    private function categoryFor(Product $root, ?NodeLevel $level): ?int
    {
        if ($level?->is_sellable && ReProject::where('product_id', $root->id)->exists()) {
            // The unit fields (area, price, type) are made on first use; make them before the form lists its fields
            RealEstateCatalog::attributeIds(RealEstateCatalog::UNIT);

            return RealEstateCatalog::category(RealEstateCatalog::UNIT)->id;
        }

        return null;
    }

    private function rules($facility, bool $creating = true): array
    {
        $placement = $creating ? [
            'parent_id' => ['required', 'integer'],
            'level_id' => ['required', 'integer', Rule::exists('node_levels', 'id')->where('facility_id', $facility->id)],
        ] : [];

        return array_merge($placement, Translations::rules(['title', 'description']), [
            'translations' => ['required', 'array', function ($attribute, $value, $fail) {
                $rows = collect($value)->filter(fn ($r) => is_array($r));
                if (!$rows->contains(fn ($r) => trim((string) ($r['title'] ?? '')) !== '')) {
                    return $fail(__('اكتب الاسم'));
                }
                foreach ($rows as $r) {
                    if (trim((string) ($r['locale'] ?? '')) !== '' && trim((string) ($r['title'] ?? '')) === '') {
                        return $fail(__('اكتب الاسم للغة المختارة، أو احذف هذه اللغة'));
                    }
                }
            }],
            'attributes' => 'nullable|array',
            'attributes.*.attribute_id' => ['required', 'integer', Rule::exists('attributes', 'id')->where(fn ($q) => $q->where('entity_type', 'product')->where(fn ($w) => $w->whereNull('facility_id')->orWhere('facility_id', $facility->id)))],
            'attributes.*.value' => 'nullable|string|max:2000',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_image' => 'nullable|boolean',
        ]);
    }

    public function store(Request $request, Product $project, RealEstateService $re)
    {
        $facility = $this->facility();
        $root = $this->root($project);
        $data = $request->validate($this->rules($facility));
        $parent = $this->node($root, $data['parent_id']);
        $level = NodeLevel::forFacility($facility->id)->findOrFail($data['level_id']);
        NodeLevels::assertPlacement($facility->id, $parent, $level);
        $categoryId = $this->categoryFor($root, $level);
        NodeFields::assertRequired((array) $request->input('attributes', []), $facility->id, $categoryId, $level->id);

        $node = DB::transaction(function () use ($request, $data, $root, $parent, $level, $categoryId, $re) {
            $node = new Product();
            $node->forceFill([
                'facility_id' => $root->facility_id, 'owner_user_id' => $root->owner_user_id ?? Auth::id(), 'parent_id' => $parent->id,
                'level_id' => $level->id, 'category_id' => $categoryId, 'city_id' => $parent->city_id ?? $root->city_id,
                'neighborhood_id' => $root->neighborhood_id, 'is_active' => true,
            ])->save();
            Translations::sync($node, $request->input('translations'), ['title', 'description']);
            ProductAttributes::setFromRows($node, $data['attributes'] ?? []);
            $this->saveImage($node, $request);
            $this->registerUnit($root, $node, $level, $re);

            return $node;
        });

        return redirect()->to(route('facility.project-tree.show', [$root, 'focus' => $node->id]) . '#node-' . $node->id)
            ->with('success', __('تمت إضافة :level', ['level' => $level->getTranslatedName()]) . ': ' . $node->title);
    }

    public function update(Request $request, Product $project, $node)
    {
        $facility = $this->facility();
        $root = $this->root($project);
        $node = $this->node($root, $node);
        $data = $request->validate($this->rules($facility, false));
        NodeFields::assertRequired((array) $request->input('attributes', []), $facility->id, $node->category_id, $node->level_id);

        DB::transaction(function () use ($request, $data, $node) {
            Translations::sync($node, $request->input('translations'), ['title', 'description']);
            ProductAttributes::setFromRows($node, $data['attributes'] ?? []);
            $this->saveImage($node, $request);
        });

        return redirect()->to(route('facility.project-tree.show', [$root, 'focus' => $node->id]) . '#node-' . $node->id)->with('success', __('تم الحفظ'));
    }

    public function destroy(Product $project, $node)
    {
        $root = $this->root($project);
        $node = $this->node($root, $node);
        abort_if($node->id === $root->id, 422, __('احذف المشروع من صفحته'));
        if (Product::where('parent_id', $node->id)->exists()) {
            return back()->withErrors(__('تحته عناصر. احذفها أولا.'));
        }
        $unit = ReUnit::where('unit_product_id', $node->id)->first();
        if ($unit && ($unit->sale()->exists() || (float) $unit->allocated_cost != 0.0)) {
            return back()->withErrors(__('هذه وحدة عليها بيع أو تكلفة موزعة، ما يمكن حذفها.'));
        }
        if ($node->contracts()->exists()) {
            return back()->withErrors(__('عليه عقود مسجلة، ما يمكن حذفه.'));
        }
        DB::transaction(function () use ($node, $unit) {
            $unit?->delete();
            $node->delete();
        });

        return redirect()->route('facility.project-tree.show', $root)->with('success', __('تم الحذف'));
    }

    /**
     * Add N nodes of one level under each chosen node, named by a pattern: {n} is the number (from "start", padded),
     * {parent} the parent's name. E.g. 10 floors under each building, or "{parent}-{n}" units under each floor.
     */
    public function bulk(Request $request, Product $project, RealEstateService $re)
    {
        $facility = $this->facility();
        $root = $this->root($project);
        $data = $request->validate([
            'parent_ids' => 'required|array|min:1|max:200',
            'parent_ids.*' => 'integer',
            'level_id' => ['required', 'integer', Rule::exists('node_levels', 'id')->where('facility_id', $facility->id)],
            'count' => 'required|integer|min:1|max:500',
            'start' => 'nullable|integer|min:0|max:1000000',
            'pad' => 'nullable|integer|min:0|max:6',
            'pattern' => ['nullable', 'string', 'max:60'],
        ], [
            'parent_ids.required' => __('اختر من الشجرة العناصر التي تضيف تحتها'),
        ]);
        $level = NodeLevel::forFacility($facility->id)->findOrFail($data['level_id']);
        // The level's fields are filled once for every new node, and the required ones must be filled here too
        $fields = NodeFields::query($facility->id, null, $level->id)->get();
        $request->validate(
            $fields->where('required', true)->mapWithKeys(fn ($f) => ['attributes.' . $f->id . '.value' => 'required'])->all(),
            [],
            $fields->mapWithKeys(fn ($f) => ['attributes.' . $f->id . '.value' => $f->getTranslatedName() ?: ('#' . $f->id)])->all()
        );
        $fieldValues = collect((array) $request->input('attributes', []))->only($fields->pluck('id')->all())->all();
        $parents = collect($data['parent_ids'])->unique()->map(fn ($id) => $this->node($root, $id));
        if ($parents->count() * (int) $data['count'] > 2000) {
            throw ValidationException::withMessages(['count' => __('الحد 2000 عنصر في المرة الواحدة')]);
        }
        foreach ($parents as $parent) {
            NodeLevels::assertPlacement($facility->id, $parent, $level, null, 'level_id');
        }
        $pattern = trim((string) ($data['pattern'] ?? '')) ?: '{n}';
        if (!str_contains($pattern, '{n}')) {
            $pattern .= ' {n}';
        }
        $categoryId = $this->categoryFor($root, $level);
        $locales = array_keys(config('locales.available', ['ar' => []]));
        // The pattern is written in the user's language: names go in that language only, unless the pattern has no words
        // of its own ("{parent}-{n}"), which then reads right in every language the parent is named in. A missing
        // language shows the default name.
        $current = app()->getLocale();
        $neutral = !preg_match('/\p{L}/u', strtr($pattern, ['{n}' => '', '{parent}' => '']));

        $made = DB::transaction(function () use ($parents, $data, $pattern, $level, $root, $categoryId, $locales, $re, $current, $neutral, $fieldValues) {
            $made = 0;
            foreach ($parents as $parent) {
                $parentTitles = $parent->translations->pluck('title', 'locale')->filter(fn ($t) => trim((string) $t) !== '');
                $nodeLocales = array_values(array_filter($locales, fn ($l) => $l === $current || ($neutral && isset($parentTitles[$l]))));
                for ($i = 0; $i < (int) $data['count']; $i++) {
                    $n = str_pad((string) ((int) ($data['start'] ?? 1) + $i), (int) ($data['pad'] ?? 0), '0', STR_PAD_LEFT);
                    $node = new Product();
                    $node->forceFill([
                        'facility_id' => $root->facility_id, 'owner_user_id' => $root->owner_user_id ?? Auth::id(), 'parent_id' => $parent->id,
                        'level_id' => $level->id, 'category_id' => $categoryId, 'city_id' => $parent->city_id ?? $root->city_id,
                        'neighborhood_id' => $root->neighborhood_id, 'is_active' => true,
                    ])->save();
                    foreach ($nodeLocales as $locale) {
                        $parentTitle = (string) ($parentTitles[$locale] ?? $parentTitles[config('app.fallback_locale', 'ar')] ?? $parentTitles->first() ?? '');
                        $node->translations()->create(['locale' => $locale, 'title' => trim(strtr($pattern, ['{n}' => $n, '{parent}' => $parentTitle]))]);
                    }
                    $fieldValues && ProductAttributes::setFromRows($node, $fieldValues);
                    $this->registerUnit($root, $node, $level, $re);
                    $made++;
                }
            }

            return $made;
        });

        return redirect()->route('facility.project-tree.show', $root)
            ->with('success', __('أضيف :n من :level', ['n' => $made, 'level' => $level->getTranslatedPluralName()]));
    }

    /** A sellable node of a development project becomes a unit in its books (costs spread over it, it can be sold). */
    private function registerUnit(Product $root, Product $node, NodeLevel $level, RealEstateService $re): void
    {
        if (!$level->is_sellable) {
            return;
        }
        $project = ReProject::where('product_id', $root->id)->where('facility_id', $root->facility_id)->first();
        $project && $re->registerUnit($project, $node);
    }

    private function saveImage(Product $node, Request $request): void
    {
        if ($request->hasFile('main_image')) {
            $old = $node->main_image;
            $node->update(['main_image' => $request->file('main_image')->store('uploads/products/images', 'public')]);
            $old && Storage::disk('public')->delete($old);
        } elseif ($request->boolean('remove_image') && $node->main_image) {
            Storage::disk('public')->delete($node->main_image);
            $node->update(['main_image' => null]);
        }
    }
}

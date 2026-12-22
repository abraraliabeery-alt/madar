<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\NodeLevel;
use App\Models\Product;
use App\Support\NodeLevels;
use App\Support\Translations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The levels of the company's project tree (land > project > building > unit > room, or project > phase > building >
 * floor > item... whatever the company works with). Names are the company's own, in every language; what a level
 * does comes from its flags. Visible to and editable by that company only.
 */
class FacilityNodeLevelController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(NodeLevel $level): NodeLevel
    {
        abort_unless((int) $level->facility_id === (int) $this->facility()->id, 404);

        return $level;
    }

    public function index()
    {
        $facility = $this->facility();
        $levels = NodeLevels::for($facility->id)->loadCount(['products', 'fields']);
        $templates = NodeLevels::templates();

        return view('facility.node-levels.index', compact('levels', 'templates'));
    }

    public function create()
    {
        $facility = $this->facility();
        $level = new NodeLevel(['is_active' => true, 'sort' => (int) NodeLevel::forFacility($facility->id)->max('sort') + 10]);

        return view('facility.node-levels.form', $this->formData($facility, $level));
    }

    public function edit(NodeLevel $level)
    {
        $this->own($level)->load(['translations', 'children', 'parents']);

        return view('facility.node-levels.form', $this->formData($this->facility(), $level));
    }

    private function formData($facility, NodeLevel $level): array
    {
        $others = NodeLevels::for($facility->id)->reject(fn ($l) => $l->id === $level->id)->values();
        // The field holding the area: number fields of this level, of the company or platform-wide
        $areaFields = Attribute::visibleTo($facility->id)->where('type', 'number')
            ->where(fn ($q) => $q->whereNull('level_id')->when($level->exists, fn ($w) => $w->orWhere('level_id', $level->id)))
            ->with('translations')->orderBy('id')->get();
        $items = Translations::items($level->exists ? $level : null, ['name', 'plural_name']);

        return compact('level', 'others', 'areaFields', 'items');
    }

    private function rules($facility, ?NodeLevel $level): array
    {
        $ownLevel = Rule::exists('node_levels', 'id')->where('facility_id', $facility->id);

        $rules = Translations::rules(['name', 'plural_name']);
        $rules['translations'] = array_map(fn ($r) => $r === 'nullable' ? 'required' : $r, $rules['translations']);

        return array_merge($rules, [
            'key' => ['nullable', 'string', 'max:60', 'alpha_dash:ascii', Rule::unique('node_levels', 'key')->where('facility_id', $facility->id)->ignore($level?->id)],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9 \-]+$/'],
            'sort' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
            'is_project_root' => 'nullable|boolean',
            'is_sellable' => 'nullable|boolean',
            'has_area' => 'nullable|boolean',
            'area_attribute_id' => ['nullable', 'integer', Rule::exists('attributes', 'id')->where('type', 'number')->where('entity_type', 'product')
                ->where(fn ($q) => $q->whereNull('facility_id')->orWhere('facility_id', $facility->id))],
            'children' => 'nullable|array',
            'children.*' => ['integer', $ownLevel],
            'parents' => 'nullable|array',
            'parents.*' => ['integer', $ownLevel],
        ]);
    }

    private function messages(): array
    {
        return [
            'translations.required' => __('أدخل اسم المستوى'),
            'key.alpha_dash' => __('المعرف حروف إنجليزية وأرقام وشرطات فقط'),
            'key.unique' => __('هذا المعرف مستخدم لمستوى آخر'),
            'icon.regex' => __('الأيقونة اسم من Font Awesome مثل: fas fa-building'),
        ];
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility, null), $this->messages());

        $level = DB::transaction(function () use ($facility, $data, $request) {
            $level = NodeLevel::create($this->attributesFrom($facility, $data, $request));
            Translations::sync($level, $request->input('translations'), ['name', 'plural_name']);
            $this->syncLinks($level, $data);

            return $level;
        });

        return redirect()->route('facility.node-levels.index')->with('success', __('تمت إضافة المستوى') . ': ' . $level->getTranslatedName());
    }

    public function update(Request $request, NodeLevel $level)
    {
        $facility = $this->facility();
        $this->own($level);
        $data = $request->validate($this->rules($facility, $level), $this->messages());
        $attrs = $this->attributesFrom($facility, $data, $request);

        if ($level->is_project_root && !$attrs['is_project_root'] && !$this->anotherProjectLevel($level)) {
            throw ValidationException::withMessages(['is_project_root' => __('لازم يبقى مستوى واحد على الأقل يمثل المشروع')]);
        }
        if ($level->is_project_root !== $attrs['is_project_root'] && $level->products()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['is_project_root' => __('عليه عناصر مسجلة، ما يمكن تغيير كونه مشروعا. أنشئ مستوى جديدا.')]);
        }

        DB::transaction(function () use ($level, $attrs, $data, $request) {
            $level->update($attrs);
            Translations::sync($level, $request->input('translations'), ['name', 'plural_name']);
            $this->syncLinks($level, $data);
        });

        return redirect()->route('facility.node-levels.index')->with('success', __('تم حفظ المستوى'));
    }

    public function destroy(NodeLevel $level)
    {
        $this->own($level);
        if ($level->products()->withTrashed()->exists()) {
            return back()->withErrors(__('عليه عناصر مسجلة. عطل المستوى بدل حذفه.'));
        }
        if ($level->is_project_root && !$this->anotherProjectLevel($level)) {
            return back()->withErrors(__('لازم يبقى مستوى واحد على الأقل يمثل المشروع'));
        }
        DB::transaction(function () use ($level) {
            Attribute::where('level_id', $level->id)->update(['level_id' => null, 'is_active' => false]);
            $level->delete();
        });

        return redirect()->route('facility.node-levels.index')->with('success', __('تم حذف المستوى'));
    }

    /** Add a template's levels (the company's edited levels are kept; only missing ones are added). */
    public function applyTemplate(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(['template' => ['required', Rule::in(array_keys(NodeLevels::templates()))]]);
        $n = NodeLevels::apply($facility->id, $data['template']);

        return redirect()->route('facility.node-levels.index')
            ->with('success', $n ? __('أضيفت :n مستويات من القالب', ['n' => $n]) : __('كل مستويات القالب موجودة عندك'));
    }

    private function attributesFrom($facility, array $data, Request $request): array
    {
        return [
            'facility_id' => $facility->id,
            'key' => $data['key'] ?? null,
            'icon' => $data['icon'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'is_active' => $request->boolean('is_active'),
            'is_project_root' => $request->boolean('is_project_root'),
            'is_sellable' => $request->boolean('is_sellable'),
            'has_area' => $request->boolean('has_area'),
            'area_attribute_id' => $request->boolean('has_area') ? ($data['area_attribute_id'] ?? null) : null,
        ];
    }

    private function syncLinks(NodeLevel $level, array $data): void
    {
        $children = collect($data['children'] ?? [])->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $level->id)->unique()->values()->all();
        $parents = collect($data['parents'] ?? [])->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $level->id)->unique()->values()->all();
        $level->children()->sync($children);
        $level->parents()->sync($parents);
    }

    private function anotherProjectLevel(NodeLevel $level): bool
    {
        return NodeLevel::forFacility($level->facility_id)->where('is_project_root', true)->whereKeyNot($level->id)->exists();
    }
}

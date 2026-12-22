<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Support\CustomFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The facility's own fields for any flexible record type (properties and every CustomFields entity):
 * defined by the company, visible only to it, offered on its forms.
 */
class FacilityAttributeController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(Attribute $attribute): Attribute
    {
        abort_unless((int) $attribute->facility_id === (int) $this->facility()->id, 404);

        return $attribute;
    }

    private function entityKeys(): array
    {
        return array_merge(['product'], array_keys(CustomFields::ENTITIES));
    }

    private function rules(Request $request, bool $creating): array
    {
        $types = CustomFields::TYPES;
        $facilityId = $this->facility()->id;

        return array_merge(\App\Support\Translations::rules(['name']), [
            'name' => 'required_without:translations|nullable|string|max:255',
            'entity_type' => [$creating ? 'required' : 'nullable', Rule::in($this->entityKeys())],
            'type' => ['required', Rule::in($types)],
            'category_id' => 'nullable|exists:categories,id',
            // A level of this company's own project tree, never another company's
            'level_id' => ['nullable', 'integer', Rule::exists('node_levels', 'id')->where('facility_id', $facilityId)],
            'required' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'options' => 'nullable|string|max:5000',
            'option_translations' => 'nullable|array',
            'option_translations.*.locale' => 'nullable|string|distinct|in:' . implode(',', array_keys(config('locales.available', ['ar' => []]))),
            'option_translations.*.options' => 'nullable|string|max:5000',
            'min_value' => 'nullable|numeric',
            'max_value' => ['nullable', 'numeric', fn ($attr, $v, $fail) => $request->filled('min_value') && (float) $v < (float) $request->input('min_value') && $fail(__('الحد الأعلى أقل من الحد الأدنى'))],
        ]);
    }

    private function saveNames(Attribute $attribute, Request $request, ?string $name): void
    {
        if ($request->has('translations')) {
            \App\Support\Translations::sync($attribute, $request->input('translations'), ['name']);

            return;
        }
        // Legacy single-name posts copy the label to every locale, as before
        foreach (array_keys(config('locales.available', [app()->getLocale() => ''])) as $locale) {
            $attribute->translations()->updateOrCreate(['locale' => $locale], ['name' => $name]);
        }
    }

    /**
     * The posted options per language: [locale => [line index => label]]. The options repeater posts
     * option_translations[i][locale|options] (one option per line, lines in the same order in every language);
     * an older single "options" box counts as the default language.
     */
    private function optionRows(array $data): array
    {
        $rows = [];
        foreach ((array) ($data['option_translations'] ?? []) as $row) {
            $locale = trim((string) ($row['locale'] ?? ''));
            $text = (string) ($row['options'] ?? '');
            if ($locale !== '' && trim($text) !== '' && !isset($rows[$locale])) {
                $rows[$locale] = array_map('trim', preg_split('/\R/u', rtrim($text)));
            }
        }
        if (!$rows && trim((string) ($data['options'] ?? '')) !== '') {
            $rows[config('app.locale', 'ar')] = array_map('trim', preg_split('/\R/u', rtrim((string) $data['options'])));
        }

        return $rows;
    }

    /**
     * One option per line of the first language; line i of every other language is that option's translation.
     * An existing option is kept (with its id, so saved values stay) when any of its labels is posted on the same line.
     */
    private function syncOptions(Attribute $attribute, array $data): void
    {
        $rows = $this->optionRows($data);
        if (!$rows) {
            return;
        }
        $base = reset($rows);
        $existing = $attribute->options()->get();
        $kept = [];
        // Compare whole rows so skipping a duplicate cannot shift the other languages.
        $seen = [];
        foreach ($base as $i => $baseLabel) {
            if ($baseLabel === '') {
                continue;
            }
            $posted = array_filter(array_map(fn ($lines) => $lines[$i] ?? '', $rows), fn ($l) => $l !== '');
            if (isset($seen[$baseLabel])) {
                if ($seen[$baseLabel] !== $posted) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'options' => __('تكرر الخيار بترجمات مختلفة. وحد ترجماته قبل الحفظ.'),
                    ]);
                }
                continue;
            }
            $seen[$baseLabel] = $posted;
            $option = $existing->first(fn ($o) => !isset($kept[$o->id]) && array_intersect($posted, $o->allLabels()))
                ?? $attribute->options()->make();
            $option->fill(['label' => $baseLabel, 'sort' => $i])->save();
            $kept[$option->id] = true;
            foreach ($rows as $locale => $lines) {
                $label = $lines[$i] ?? '';
                $label === ''
                    ? $option->translations()->where('locale', $locale)->delete()
                    : $option->translations()->updateOrCreate(['locale' => $locale], ['label' => $label]);
            }
            $option->translations()->whereNotIn('locale', array_keys($rows))->delete();
        }
        $removed = $existing->except(array_keys($kept))->modelKeys();
        if ($removed && AttributeValue::whereIn('option_id', $removed)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'options' => __('لا يمكن حذف خيار مرتبط ببيانات محفوظة.'),
            ]);
        }
        $attribute->options()->whereIn('id', $removed)->delete();
    }

    public function index()
    {
        $facility = $this->facility();
        $levels = \App\Support\NodeLevels::for($facility->id);
        $levelFilter = request()->integer('level_id') ?: null;
        $categoryFilter = request()->integer('category_id') ?: null;
        $attributes = Attribute::where('facility_id', $facility->id)
            ->when($levelFilter, fn ($q) => $q->where('level_id', $levelFilter))
            ->when($categoryFilter, fn ($q) => $q->where('category_id', $categoryFilter))
            ->with(['translations', 'category.translations', 'options', 'level.translations'])
            ->withCount('values')->orderBy('entity_type')->orderBy('id')->get();
        $categories = Category::with('translations')->get();
        $entities = ['product' => __('العقارات والمشاريع')] + CustomFields::entities();

        return view('facility.attributes.index', [
            'attributes' => $attributes, 'categories' => $categories, 'entities' => $entities, 'types' => CustomFields::TYPES,
            'levels' => $levels, 'levelFilter' => $levelFilter, 'categoryFilter' => $categoryFilter,
        ]);
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($request, true));
        $this->assertSelectHasOptions($data);

        DB::transaction(function () use ($data, $facility, $request) {
            $isProduct = $data['entity_type'] === 'product';
            $attribute = Attribute::create([
                'facility_id' => $facility->id,
                'entity_type' => $data['entity_type'],
                'type' => $data['type'],
                'category_id' => $isProduct ? ($data['category_id'] ?? null) : null,
                'level_id' => $isProduct ? ($data['level_id'] ?? null) : null,
                'required' => $request->boolean('required'),
                'show_in_card' => !$isProduct && $request->boolean('show_in_list'),
                'is_active' => true,
                'min_value' => $data['type'] === 'number' ? ($data['min_value'] ?? null) : null,
                'max_value' => $data['type'] === 'number' ? ($data['max_value'] ?? null) : null,
            ]);
            $this->saveNames($attribute, $request, $data['name'] ?? null);
            $data['type'] === 'select' && $this->syncOptions($attribute, $data);
        });

        return redirect()->route('facility.attributes.index', array_filter(['level_id' => $data['level_id'] ?? null]))->with('success', __('تمت إضافة الحقل'));
    }

    public function update(Request $request, Attribute $attribute)
    {
        $this->own($attribute);
        $request->merge(['entity_type' => $attribute->entity_type]);
        $data = $request->validate($this->rules($request, false));
        $data['entity_type'] = $attribute->entity_type;
        $this->assertSelectHasOptions($data);

        if ($data['type'] !== $attribute->type && $this->hasData($attribute)) {
            return back()->withErrors(['type' => __('عليه بيانات مسجلة، ما يمكن تغيير نوعه. أنشئ حقلا جديدا.')])->withInput();
        }

        DB::transaction(function () use ($attribute, $data, $request) {
            $isProduct = $attribute->entity_type === 'product';
            $attribute->update([
                'type' => $data['type'],
                'category_id' => $isProduct ? ($data['category_id'] ?? null) : null,
                'level_id' => $isProduct ? ($data['level_id'] ?? null) : null,
                'required' => $request->boolean('required'),
                'show_in_card' => $isProduct ? $attribute->show_in_card : $request->boolean('show_in_list'),
                'is_active' => $request->boolean('is_active'),
                'min_value' => $data['type'] === 'number' ? ($data['min_value'] ?? null) : null,
                'max_value' => $data['type'] === 'number' ? ($data['max_value'] ?? null) : null,
            ]);
            $this->saveNames($attribute, $request, $data['name'] ?? null);
            $data['type'] === 'select' && $this->syncOptions($attribute, $data);
        });

        return redirect()->route('facility.attributes.index')->with('success', __('تم حفظ الحقل'));
    }

    public function destroy(Attribute $attribute)
    {
        $this->own($attribute);
        if ($this->hasData($attribute)) {
            return back()->withErrors(__('عليه بيانات مسجلة. عطل الحقل بدل حذفه.'));
        }
        DB::transaction(function () use ($attribute) {
            $attribute->translations()->delete();
            $attribute->options()->delete();
            $attribute->delete();
        });

        return redirect()->route('facility.attributes.index')->with('success', __('تم حذف الحقل'));
    }

    private function hasData(Attribute $attribute): bool
    {
        return AttributeValue::where('attribute_id', $attribute->id)->exists();
    }

    private function assertSelectHasOptions(array $data): void
    {
        if (($data['type'] ?? null) === 'select' && !collect($this->optionRows($data))->flatten()->filter()->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['options' => __('أدخل خيارا واحدا على الأقل (كل خيار في سطر)')]);
        }
    }

    /**
     * Fields for a product / project / tree-node form: the category's fields (platform-wide and this facility's own),
     * plus the fields of the node's level when level_id is given. Same shape as the public API, with select options.
     */
    public function byCategory(Request $request)
    {
        $facility = $this->facility();
        $request->validate([
            'category_id' => 'required_without:level_id|nullable|exists:categories,id',
            'level_id' => ['nullable', 'integer', Rule::exists('node_levels', 'id')->where('facility_id', $facility->id)],
        ]);
        $locale = app()->getLocale();

        $fields = \App\Support\NodeFields::query($facility->id, $request->integer('category_id') ?: null, $request->integer('level_id') ?: null)->get();

        // The form controls themselves, from the one shared partial (values[id] = what the form already holds)
        if ($request->query('format') === 'html') {
            return response()->view('components.node-fields', [
                'fields' => $fields,
                'values' => array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $request->query('values', [])),
                'emptyText' => __('لا توجد خصائص لهذه الفئة بعد.'),
                'emptyLink' => route('facility.attributes.index'),
            ]);
        }

        $data = $fields
            ->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'required' => $a->required,
                'icon' => $a->icon,
                'name' => $a->getTranslatedName($locale),
                'own' => $a->facility_id !== null,
                'level_id' => $a->level_id,
                'options' => $a->type === 'select' ? $a->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values()->all() : [],
            ]);

        return response()->json(['success' => true, 'data' => $data]);
    }
}

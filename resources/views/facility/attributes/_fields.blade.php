@php $uid = 'f' . ($a?->id ?? 'new'); @endphp
<div data-attr-form="{{ $uid }}">
<div class="mb-3">
    @include('components.translations-repeater', [
        'locales' => config('locales.available', []),
        'namePrefix' => 'translations',
        'fields' => [[
            'type' => 'input',
            'key' => 'name',
            'label' => __('اسم الحقل'),
            'requiredFirst' => true,
            'placeholder' => __('مثال: رقم الصك، اسم المطور'),
        ]],
        'items' => $a ? $a->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all() : [],
        'maxItems' => count(config('locales.available', [])) ?: null,
    ])
</div>
<div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
    <div>
        <label>{{ __('يظهر في') }}</label>
        @if($a)
            <input value="{{ $entities[$a->entity_type] ?? $a->entity_type }}" disabled class="w-full">
        @else
            <select name="entity_type" class="w-full" data-role="entity">
                @foreach($entities as $key => $label)
                    <option value="{{ $key }}" @selected(old('entity_type', 'product') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        @endif
    </div>
    <div>
        <label>{{ __('النوع') }}</label>
        <select name="type" class="w-full" data-role="type">
            @foreach($types as $t)
                <option value="{{ $t }}" @selected(($a->type ?? old('type')) === $t)>{{ $typeLabels[$t] }}</option>
            @endforeach
        </select>
    </div>
</div>
<div class="grid grid-cols-1 md:grid-cols-4 gap-3 mt-3">
    <div data-show="product">
        <label>{{ __('مستوى المشروع') }}</label>
        <select name="level_id" class="w-full">
            <option value="">{{ __('حسب التصنيف (كل المستويات)') }}</option>
            @foreach($levels as $l)
                <option value="{{ $l->id }}" @selected((int) old('level_id', $a->level_id ?? ($a ? null : $levelFilter)) === $l->id)>{{ $l->getTranslatedName() }}</option>
            @endforeach
        </select>
    </div>
    <div data-show="product">
        <label>{{ __('التصنيف') }}</label>
        <select name="category_id" class="w-full">
            <option value="">{{ __('كل التصنيفات') }}</option>
            @foreach($categories as $c)
                <option value="{{ $c->id }}" @selected((int) ($a->category_id ?? old('category_id')) === $c->id)>{{ $catName($c) }}</option>
            @endforeach
        </select>
    </div>
    <div class="md:col-span-4" data-show-type="select">
        @php
            // One card per language: its options one per line, in the same order as the first language's lines
            $optionLocales = $a ? $a->options->flatMap(fn ($o) => $o->translations->pluck('locale'))->unique()->values() : collect();
            $optionItems = $optionLocales->map(fn ($loc) => [
                'locale' => $loc,
                'options' => $a->options->map(fn ($o) => $o->labelIn($loc, false) ?? '')->implode("\n"),
            ])->all();
            if (!$optionItems && $a && $a->options->isNotEmpty()) {
                $optionItems = [['locale' => config('app.locale', 'ar'), 'options' => $a->options->map(fn ($o) => $o->getRawOriginal('label'))->implode("\n")]];
            }
        @endphp
        @include('components.translations-repeater', [
            'locales' => config('locales.available', []),
            'namePrefix' => 'option_translations',
            'id' => 'opt_' . $uid,
            'addLabel' => __('إضافة الخيارات بلغة أخرى (اختياري)'),
            'fields' => [[
                'type' => 'textarea',
                'key' => 'options',
                'rows' => 4,
                'label' => __('الخيارات (كل خيار في سطر، وبنفس الترتيب في كل لغة)'),
                'placeholder' => __('مثال: شمالي'),
            ]],
            'items' => $optionItems,
            'maxItems' => count(config('locales.available', [])) ?: null,
        ])
        @error('options') <div class="text-danger small">{{ $message }}</div> @enderror
    </div>
    <div data-show-type="number"><label>{{ __('الحد الأدنى') }}</label><input type="number" step="any" name="min_value" value="{{ old('min_value', $a?->min_value !== null ? (float) $a->min_value : '') }}" class="w-full"></div>
    <div data-show-type="number"><label>{{ __('الحد الأعلى') }}</label><input type="number" step="any" name="max_value" value="{{ old('max_value', $a?->max_value !== null ? (float) $a->max_value : '') }}" class="w-full"></div>
</div>
<div class="flex gap-5 mt-3 text-sm">
    <label class="flex items-center gap-2"><input type="checkbox" name="required" value="1" @checked($a?->required)> {{ __('إلزامي') }}</label>
    <label class="flex items-center gap-2" data-hide-for="product"><input type="checkbox" name="show_in_list" value="1" @checked($a?->show_in_card)> {{ __('عمود في القائمة') }}</label>
    @if($a)
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> {{ __('مفعل') }}</label>
    @endif
</div>
</div>
<script>
(function () {
    var root = document.querySelector('[data-attr-form="{{ $uid }}"]'); if (!root) return;
    var form = root.closest('form'), type = form.querySelector('[data-role=type]'), entity = form.querySelector('[data-role=entity]');
    var current = {{ \Illuminate\Support\Js::from($a?->entity_type ?? 'product') }};
    function sync() {
        var e = entity ? entity.value : current;
        form.querySelectorAll('[data-show]').forEach(function (n) { n.style.display = n.dataset.show === e ? '' : 'none'; });
        form.querySelectorAll('[data-hide-for]').forEach(function (n) { n.style.display = n.dataset.hideFor === e ? 'none' : ''; });
        form.querySelectorAll('[data-show-type]').forEach(function (n) { n.style.display = n.dataset.showType === type.value ? '' : 'none'; });
    }
    type.addEventListener('change', sync); entity && entity.addEventListener('change', sync); sync();
})();
</script>

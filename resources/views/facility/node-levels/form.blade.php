@extends('facility.layouts.app')

@section('title', $level->exists ? __('تعديل المستوى') : __('إضافة مستوى'))

@php
    $nameItems = collect($items ?? [])->sortBy(fn ($r) => ($r['locale'] ?? '') === 'ar' ? 0 : 1)->values();
    if (($nameItems->first()['locale'] ?? null) !== 'ar') {
        $nameItems->prepend(['locale' => 'ar']);
    }
    $childIds = collect(old('children', $level->exists ? $level->children->pluck('id')->all() : []))->map(fn ($v) => (int) $v)->all();
    $parentIds = collect(old('parents', $level->exists ? $level->parents->pluck('id')->all() : []))->map(fn ($v) => (int) $v)->all();
    $flag = fn ($f) => (bool) old($f, $level->{$f});
@endphp

@section('content')
<div class="container mx-auto px-4 py-6" style="max-width:900px">
    <div class="mb-4">
        <a href="{{ route('facility.node-levels.index') }}" class="text-sm tone-text"><i class="fas fa-arrow-right ml-1"></i>{{ __('مستويات المشاريع') }}</a>
        <h1 class="text-2xl font-bold mt-1">{{ $level->exists ? __('تعديل المستوى') . ': ' . $level->getTranslatedName() : __('إضافة مستوى') }}</h1>
    </div>

    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ $level->exists ? route('facility.node-levels.update', $level) : route('facility.node-levels.store') }}" class="bg-white rounded-lg shadow-sm p-5">
        @csrf
        @if($level->exists) @method('PUT') @endif

        {{-- 1. Name in every language: same component as projects and products --}}
        <div class="mb-4">
            @include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'items' => $nameItems->all(),
                'addLabel' => __('إضافة الاسم بلغة أخرى (اختياري)'),
                'fields' => [
                    ['key' => 'name', 'label' => __('اسم المستوى (مفرد)'), 'requiredFirst' => true, 'placeholder' => __('مثال: عمارة، طابق، شقة')],
                    ['key' => 'plural_name', 'label' => __('الجمع'), 'placeholder' => __('مثال: عمارات، طوابق، شقق')],
                ],
            ])
        </div>

        {{-- 2. Place in the tree --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="font-semibold text-sm">{{ __('يأتي تحته (المستويات المسموحة كأبناء)') }}</label>
                <select name="children[]" multiple size="{{ max(3, min(8, $others->count())) }}" class="w-full">
                    @foreach($others as $o)
                        <option value="{{ $o->id }}" @selected(in_array($o->id, $childIds, true))>{{ $o->getTranslatedName() }}</option>
                    @endforeach
                </select>
                <p class="text-xs tone-muted mt-1">{{ __('اضغط Ctrl لاختيار أكثر من مستوى.') }}</p>
            </div>
            <div>
                <label class="font-semibold text-sm">{{ __('يأتي هو تحت') }}</label>
                <select name="parents[]" multiple size="{{ max(3, min(8, $others->count())) }}" class="w-full">
                    @foreach($others as $o)
                        <option value="{{ $o->id }}" @selected(in_array($o->id, $parentIds, true))>{{ $o->getTranslatedName() }}</option>
                    @endforeach
                </select>
                <p class="text-xs tone-muted mt-1">{{ __('مثلا: "طابق" يأتي تحت "مبنى".') }}</p>
            </div>
        </div>

        {{-- 3. What the level does --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4 text-sm">
            <label class="flex items-start gap-2 p-3 rounded border">
                <input type="hidden" name="is_project_root" value="0">
                <input type="checkbox" name="is_project_root" value="1" @checked($flag('is_project_root'))>
                <span><b>{{ __('هذا هو المشروع') }}</b><br><span class="text-xs tone-muted">{{ __('يظهر في قائمة المشاريع وتربط به العقود والتكاليف والتقارير.') }}</span></span>
            </label>
            <label class="flex items-start gap-2 p-3 rounded border">
                <input type="hidden" name="is_sellable" value="0">
                <input type="checkbox" name="is_sellable" value="1" @checked($flag('is_sellable'))>
                <span><b>{{ __('يباع أو يؤجر') }}</b><br><span class="text-xs tone-muted">{{ __('يصير وحدة في الحسابات: توزيع التكلفة والبيع والتسليم.') }}</span></span>
            </label>
            <label class="flex items-start gap-2 p-3 rounded border">
                <input type="hidden" name="has_area" value="0">
                <input type="checkbox" name="has_area" value="1" @checked($flag('has_area')) id="hasArea">
                <span><b>{{ __('له مساحة') }}</b><br><span class="text-xs tone-muted">{{ __('تجمع مساحته في المستويات الأعلى.') }}</span></span>
            </label>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-4 text-sm">
            <div class="md:col-span-2" id="areaField">
                <label>{{ __('حقل المساحة') }}</label>
                <select name="area_attribute_id" class="w-full">
                    <option value="">{{ __('الحقل المسمى "المساحة" (افتراضي)') }}</option>
                    @foreach($areaFields as $f)
                        <option value="{{ $f->id }}" @selected((int) old('area_attribute_id', $level->area_attribute_id) === $f->id)>{{ $f->getTranslatedName() ?: ('#' . $f->id) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>{{ __('الترتيب') }}</label>
                <input type="number" name="sort" min="0" value="{{ old('sort', $level->sort) }}" class="w-full">
            </div>
            <div>
                <label>{{ __('الأيقونة') }}</label>
                <input type="text" name="icon" value="{{ old('icon', $level->icon) }}" class="w-full" dir="ltr" placeholder="fas fa-building">
            </div>
            <div>
                <label>{{ __('معرف (اختياري)') }}</label>
                <input type="text" name="key" value="{{ old('key', $level->key) }}" class="w-full" dir="ltr" placeholder="building">
            </div>
            <label class="flex items-center gap-2 mt-6">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked($flag('is_active'))> {{ __('مفعل') }}
            </label>
        </div>

        <div class="flex gap-2">
            <button class="btn btn-primary"><i class="fas fa-check me-1"></i>{{ $level->exists ? __('حفظ') : __('إضافة المستوى') }}</button>
            @if($level->exists)
                <a href="{{ route('facility.attributes.index', ['level_id' => $level->id]) }}" class="btn btn-outline-secondary"><i class="fas fa-sliders me-1"></i>{{ __('حقول هذا المستوى') }}</a>
            @endif
        </div>
    </form>
</div>
<script>
(function () {
    var cb = document.getElementById('hasArea'), box = document.getElementById('areaField');
    function sync() { box.style.display = cb.checked ? '' : 'none'; }
    cb.addEventListener('change', sync); sync();
})();
</script>
@endsection

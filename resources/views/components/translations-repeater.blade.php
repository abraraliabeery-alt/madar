@props([
    'locales' => [],
    'namePrefix' => 'translations',
    'fields' => [],
    'items' => null,
    'addLabel' => __('إضافة بلغة أخرى (اختياري)'),
    'removeLabel' => __('حذف الترجمة'),
    'minItems' => 1,
    'maxItems' => null,
    'errorBag' => 'default',
    'wrapperClass' => '',
    'inputClass' => ''
])

@php
    $rid = $attributes->get('id', 'tr_' . uniqid());

    $normalizedLocales = [];
    foreach ($locales as $k => $v) {
        if (is_array($v)) {
            $normalizedLocales[] = ['code' => $k, 'label' => ($v['native'] ?? $v['native_name'] ?? $v['name'] ?? strtoupper($k))];
        } else {
            $normalizedLocales[] = ['code' => is_string($k) ? $k : (string) $v, 'label' => is_string($v) ? $v : strtoupper((string) $v)];
        }
    }

    $itemsOld = old($namePrefix);
    $initialItems = is_array($items) ? $items : [];
    $items = is_array($itemsOld) && count($itemsOld) ? $itemsOld : (count($initialItems) ? $initialItems : [[]]);

    // One card per language at most: never more cards than available languages
    if (is_null($maxItems) && count($normalizedLocales)) {
        $maxItems = count($normalizedLocales);
    }
    if (!is_null($maxItems)) {
        $items = array_slice($items, 0, (int) $maxItems);
    }

    $fields = is_array($fields) ? $fields : [];

    // Same way as the project form: Arabic first (its card shows bare, with no language picker or remove button),
    // other languages are optional cards added from one button
    if (!(is_array($itemsOld) && count($itemsOld))) {
        $items = collect($items)->sortBy(fn ($r) => (data_get($r, 'locale') ?? 'ar') === 'ar' ? 0 : 1)->values()->all();
    }
    $genericAdd = [__('admin.ui.layout.add_new'), __('إضافة ترجمة'), __('إضافة لغة'), __('facility.tenants.add_translation'), __('facility.products.create.add_translation')];
    if (in_array($addLabel, $genericAdd, true)) {
        $addLabel = __('إضافة بلغة أخرى (اختياري)');
    }
@endphp

@once
    <style>
        .tr-error { background:#fdecea !important; color:#842029 !important; border:1px solid #f1aeb5 !important; border-radius:.5rem; padding:.5rem .75rem; font-size:.85rem; margin-bottom:.5rem; }
        [data-tr-repeater] .is-invalid { border-color:#dc3545 !important; box-shadow:0 0 0 .15rem rgba(220,53,69,.2) !important; }
        [data-tr-repeater] .invalid-feedback.d-block { color:#dc3545 !important; }
        [data-tr-item].tr-primary { border:0 !important; box-shadow:none !important; background:transparent; }
        /* theme.css يفرض border على .card داخل dash-content بـ specificity 0-5-0 — نحتاج 0-6-0 للتغلب عليه */
        .dash-content [data-tr-repeater] [data-tr-item].tr-primary.tr-primary.card { border:0 !important; box-shadow:none !important; border-radius:0 !important; }
        [data-tr-item].tr-primary > .card-body { padding:0; }
        [data-tr-item].tr-primary > .card-body > .d-flex:first-child { display:none !important; }
        [data-tr-item].tr-primary > .card-body > .row { margin-top:0 !important; }
    </style>
@endonce
<div
    class="mb-3 {{ $wrapperClass }}"
    data-tr-repeater="{{ $rid }}"
    data-tr-name-prefix="{{ $namePrefix }}"
    data-tr-min="{{ (int) $minItems }}"
    data-tr-max="{{ is_null($maxItems) ? '' : (int) $maxItems }}"
    data-tr-duplicate-msg="{{ __('هذه اللغة مستخدمة بالفعل، اختر لغة أخرى') }}"
>
    @error($namePrefix, $errorBag)
        <div class="tr-error" role="alert">{{ $message }}</div>
    @enderror
    <div class="vstack gap-3" data-tr-items>
        @foreach($items as $i => $it)
            @include('components.partials.translations-repeater-item', [
                'index' => $i,
                'item' => $it,
                'fields' => $fields,
                'namePrefix' => $namePrefix,
                'normalizedLocales' => $normalizedLocales,
                'removeLabel' => $removeLabel,
                'errorBag' => $errorBag,
                'template' => false,
                'inputClass' => $inputClass,
            ])
        @endforeach
    </div>

    @if(count($normalizedLocales) > 1)
    <div class="mt-1 mb-0">
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-tr-add>
            <i class="fas fa-plus ms-1"></i>{{ $addLabel }}
        </button>
    </div>
    @endif
</div>

<template id="{{ $rid }}_tpl">
    @include('components.partials.translations-repeater-item', [
        'index' => '__INDEX__',
        'item' => [],
        'fields' => $fields,
        'namePrefix' => $namePrefix,
        'normalizedLocales' => $normalizedLocales,
        'removeLabel' => $removeLabel,
        'errorBag' => $errorBag,
        'template' => true,
        'inputClass' => $inputClass,
    ])
</template>

@push('scripts')
    @once
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/js/app.js'])
        @else
            <script src="{{ asset('js/components/translations-repeater.js') }}"></script>
        @endif
    @endonce
@endpush






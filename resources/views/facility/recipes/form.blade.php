@extends('facility.layouts.app')

@section('title', $recipe->exists ? __('تعديل الوصفة') : __('وصفة إنتاج جديدة'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $rows = old('items', $lines);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ $recipe->exists ? __('تعديل الوصفة') . ' ' . $recipe->name : __('وصفة إنتاج جديدة') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $recipe->exists ? route('facility.recipes.update', $recipe) : route('facility.recipes.store') }}">
        @csrf
        @if($recipe->exists) @method('PUT') @endif

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [['key' => 'name', 'label' => __('اسم الصنف المنتج'), 'requiredFirst' => true, 'placeholder' => __('مثال: باب ألمنيوم 90×210')]],
                    'items' => $recipe->exists ? $recipe->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all() : [],
                ])
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('وحدة المنتج') }}</label>
                <input name="unit" value="{{ old('unit', $recipe->unit) }}" maxlength="30" class="{{ $cls }}" placeholder="{{ __('حبة، متر...') }}">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('ملاحظات') }}</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $cls }}">{{ old('notes', $recipe->notes) }}</textarea>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-gray-700">{{ __('المواد لكل وحدة منتجة') }}</h2>
                <button type="button" id="addItem" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ مادة') }}</button>
            </div>
            <div id="items" class="space-y-3">
                @foreach($rows as $i => $row)
                    <div class="item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start">
                        <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" placeholder="{{ __('المادة') }}" required maxlength="255" class="col-span-4 md:col-span-6 {{ $cls }}">
                        <input name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" placeholder="{{ __('الوحدة') }}" maxlength="30" class="col-span-2 {{ $cls }}">
                        <input type="number" step="0.001" min="0.001" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" placeholder="{{ __('الكمية لكل وحدة') }}" required class="col-span-1 md:col-span-3 {{ $cls }}">
                        <button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ route('facility.recipes.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>

<script>
(function () {
    var box = document.getElementById('items');
    var next = box.querySelectorAll('.item-row').length;
    var cls = {{ \Illuminate\Support\Js::from($cls) }};
    var ph = {d: {{ \Illuminate\Support\Js::from(__('المادة')) }}, u: {{ \Illuminate\Support\Js::from(__('الوحدة')) }}, q: {{ \Illuminate\Support\Js::from(__('الكمية لكل وحدة')) }}};
    document.getElementById('addItem').addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start';
        row.innerHTML = '<input name="items[' + next + '][description]" placeholder="' + ph.d + '" required maxlength="255" class="col-span-4 md:col-span-6 ' + cls + '">' +
            '<input name="items[' + next + '][unit]" placeholder="' + ph.u + '" maxlength="30" class="col-span-2 ' + cls + '">' +
            '<input type="number" step="0.001" min="0.001" name="items[' + next + '][quantity]" value="1" placeholder="' + ph.q + '" required class="col-span-1 md:col-span-3 ' + cls + '">' +
            '<button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>';
        box.appendChild(row);
        next++;
    });
    box.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-item') && box.querySelectorAll('.item-row').length > 1) {
            e.target.closest('.item-row').remove();
        }
    });
})();
</script>
@endsection

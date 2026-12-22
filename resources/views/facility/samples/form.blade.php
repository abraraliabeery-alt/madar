@extends('facility.layouts.app')

@section('title', $sample->exists ? __('تعديل طلب العينة') : __('طلب عينة جديد'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $projectName = fn ($p) => ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ $sample->exists ? __('تعديل طلب العينة') . ' ' . $sample->number : __('طلب عينة جديد') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $sample->exists ? route('facility.samples.update', $sample) : route('facility.samples.store') }}" enctype="multipart/form-data">
        @csrf
        @if($sample->exists) @method('PUT') @endif

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [
                        ['key' => 'title', 'label' => __('عنوان العينة'), 'requiredFirst' => true],
                        ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3],
                    ],
                    'items' => $sample->exists ? $sample->translations->map(fn ($t) => ['locale' => $t->locale, 'title' => $t->title, 'description' => $t->description])->values()->all() : [],
                ])
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل') }} <span class="text-red-500">*</span></label>
                <select name="client_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id', $sample->client_id) === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المشروع (اختياري)') }}</label>
                <select name="product_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($projects as $p)<option value="{{ $p->id }}" @selected((int) old('product_id', $sample->product_id) === $p->id)>{{ $projectName($p) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المسؤول عن التنفيذ') }}</label>
                <select name="assigned_to" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($team as $u)<option value="{{ $u->id }}" @selected((int) old('assigned_to', $sample->assigned_to) === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ الاستحقاق') }}</label>
                <input type="date" name="due_date" value="{{ old('due_date', $sample->due_date?->toDateString()) }}" class="{{ $cls }}">
            </div>
            @php $isFree = (bool) old('is_free', $sample->is_free ? 1 : 0); @endphp
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('نوع العينة') }} <span class="text-red-500">*</span></label>
                <div class="flex gap-3" id="sampleKind">
                    <label class="flex-1 flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-lg cursor-pointer text-sm">
                        <input type="radio" name="is_free" value="1" @checked($isFree)> {{ __('مجانية') }}
                    </label>
                    <label class="flex-1 flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-lg cursor-pointer text-sm">
                        <input type="radio" name="is_free" value="0" @checked(!$isFree)> {{ __('مدفوعة') }}
                    </label>
                </div>
            </div>
            <div id="samplePriceBox" @if($isFree) style="display:none" @endif>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('السعر') }} ({{ __('ر.س') }}) <span class="text-red-500">*</span></label>
                <input type="number" step="0.01" min="0.01" name="cost" id="samplePrice" value="{{ old('cost', (float) $sample->cost ?: '') }}" class="{{ $cls }}" @if($isFree) disabled @else required @endif>
            </div>
            @php $imageUrl = $sample->imageUrl(); @endphp
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('صورة العينة') }}</label>
                <div class="flex items-start gap-4 flex-wrap">
                    <div id="sampleImagePreview" class="w-40 h-40 rounded-lg border border-dashed border-gray-300 bg-gray-50 flex items-center justify-center overflow-hidden text-xs text-gray-400">
                        @if($imageUrl)<img src="{{ $imageUrl }}" alt="" class="w-full h-full object-cover">@else{{ __('لا توجد صورة') }}@endif
                    </div>
                    <div class="flex-1 min-w-[200px] space-y-2">
                        <input type="file" name="image" id="sampleImage" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">
                        <p class="text-xs text-gray-500">{{ __('JPG أو PNG أو WEBP، حتى 5 ميجابايت.') }}</p>
                        @if($imageUrl)
                            <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="remove_image" value="1" id="sampleRemoveImage"> {{ __('حذف الصورة الحالية') }}</label>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <x-custom-fields entity="sample_order" :model="$sample" />

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ $sample->exists ? route('facility.samples.show', $sample) : route('facility.samples.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
<script>
(function () {
    // Paid → show and require the price; free → hide it and send nothing
    var box = document.getElementById('samplePriceBox'), price = document.getElementById('samplePrice');
    document.querySelectorAll('#sampleKind input[name="is_free"]').forEach(function (r) {
        r.addEventListener('change', function () {
            var paid = document.querySelector('#sampleKind input[name="is_free"]:checked').value === '0';
            box.style.display = paid ? '' : 'none';
            price.disabled = !paid;
            price.required = paid;
            if (paid) price.focus();
        });
    });
    // Instant preview of the chosen image before saving
    var input = document.getElementById('sampleImage'), preview = document.getElementById('sampleImagePreview');
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;
        if (!/^image\//.test(file.type)) { alert(@json(__('اختر ملف صورة'))); input.value = ''; return; }
        var img = document.createElement('img');
        img.className = 'w-full h-full object-cover';
        img.src = URL.createObjectURL(file);
        img.onload = function () { URL.revokeObjectURL(img.src); };
        preview.innerHTML = '';
        preview.appendChild(img);
        var rm = document.getElementById('sampleRemoveImage');
        if (rm) rm.checked = false;
    });
})();
</script>
@endsection

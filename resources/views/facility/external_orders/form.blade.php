@extends('facility.layouts.app')

@section('title', __('طلب تصنيع خارجي'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $rows = old('items', $lines);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('طلب تصنيع خارجي') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('facility.external-orders.store') }}">
        @csrf

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [
                        ['key' => 'title', 'label' => __('عنوان الطلب'), 'requiredFirst' => true, 'placeholder' => __('مثال: تصنيع أبواب مشروع الرياض')],
                        ['key' => 'description', 'label' => __('الوصف / المواصفات'), 'type' => 'textarea', 'rows' => 3],
                    ],
                ])
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المصنع الشريك') }} <span class="text-red-500">*</span></label>
                <select name="partner_facility_id" required class="{{ $cls }}">
                    <option value="">{{ __('اختر المنشأة') }}</option>
                    @foreach($partners as $p)<option value="{{ $p->id }}" @selected((int) old('partner_facility_id') === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                @if($partners->isEmpty())
                    <p class="mt-1 text-xs text-gray-500">{{ __('لا توجد مصانع أخرى على المنصة بعد') }}</p>
                @endif
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل') }}</label>
                <select name="client_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id') === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المشروع') }}</label>
                <select name="project_ref" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($projects as $p)
                        <option value="{{ $p['value'] }}" @selected(old('project_ref') === $p['value'])>
                            {{ $p['label'] }}{{ $p['group'] === 'development' ? ' (' . __('تطوير') . ')' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المبلغ المتفق عليه') }}</label>
                <input type="number" step="0.01" min="0" name="agreed_total" value="{{ old('agreed_total') }}" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ الاستحقاق') }}</label>
                <input type="date" name="due_date" value="{{ old('due_date') }}" class="{{ $cls }}">
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-gray-700">{{ __('البنود المطلوب تصنيعها') }}</h2>
                <button type="button" id="addItem" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ بند') }}</button>
            </div>
            <div id="items" class="space-y-3">
                @foreach($rows as $i => $row)
                    <div class="item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start">
                        <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" placeholder="{{ __('الوصف') }}" required maxlength="255" class="col-span-4 md:col-span-7 {{ $cls }}">
                        <input name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" placeholder="{{ __('الوحدة') }}" maxlength="30" class="col-span-2 {{ $cls }}">
                        <input type="number" step="0.001" min="0.001" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" placeholder="{{ __('الكمية') }}" required class="col-span-1 md:col-span-2 {{ $cls }}">
                        <button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('إرسال للمصنع') }}</button>
            <a href="{{ route('facility.external-orders.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>

<script>
(function () {
    var box = document.getElementById('items');
    var next = box.querySelectorAll('.item-row').length;
    var cls = {{ \Illuminate\Support\Js::from($cls) }};
    var ph = {d: {{ \Illuminate\Support\Js::from(__('الوصف')) }}, u: {{ \Illuminate\Support\Js::from(__('الوحدة')) }}, q: {{ \Illuminate\Support\Js::from(__('الكمية')) }}};
    document.getElementById('addItem').addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start';
        row.innerHTML = '<input name="items[' + next + '][description]" placeholder="' + ph.d + '" required maxlength="255" class="col-span-4 md:col-span-7 ' + cls + '">' +
            '<input name="items[' + next + '][unit]" placeholder="' + ph.u + '" maxlength="30" class="col-span-2 ' + cls + '">' +
            '<input type="number" step="0.001" min="0.001" name="items[' + next + '][quantity]" value="1" placeholder="' + ph.q + '" required class="col-span-1 md:col-span-2 ' + cls + '">' +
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

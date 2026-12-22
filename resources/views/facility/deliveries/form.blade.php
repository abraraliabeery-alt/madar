@extends('facility.layouts.app')

@section('title', __('إذن تسليم جديد'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $rows = old('items', $lines);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('إذن تسليم جديد') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('facility.deliveries.store') }}">
        @csrf

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('أمر العمل (اختياري)') }}</label>
                <select name="work_order_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($workOrders as $w)<option value="{{ $w->id }}" @selected((int) old('work_order_id', $note->work_order_id) === $w->id)>{{ $w->number }} — {{ $w->title }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل') }}</label>
                <select name="client_id" id="clientSelect" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($clients as $c)<option value="{{ $c->id }}" data-phone="{{ $c->phone }}" @selected((int) old('client_id', $note->client_id) === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                @if($clients->isEmpty())<p class="text-xs text-gray-400 mt-1">{{ __('سجل العميل أولا من') }} <a class="text-indigo-600 hover:underline" href="{{ route('facility.clients.create') }}">{{ __('سجل العملاء') }}</a></p>@endif
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('جوال العميل') }}</label>
                <input name="client_phone" id="clientPhone" value="{{ old('client_phone', $note->client_phone) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العنوان') }}</label>
                <input name="address" value="{{ old('address', $note->address) }}" maxlength="1000" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('اسم السائق') }}</label>
                <input name="driver_name" value="{{ old('driver_name', $note->driver_name) }}" maxlength="255" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('رقم المركبة') }}</label>
                <input name="vehicle_no" value="{{ old('vehicle_no', $note->vehicle_no) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-gray-700">{{ __('البنود المسلمة') }}</h2>
                <button type="button" id="addItem" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ بند') }}</button>
            </div>
            <div id="items" class="space-y-3">
                @foreach($rows as $i => $row)
                    <div class="item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start">
                        <input type="hidden" name="items[{{ $i }}][work_order_item_id]" value="{{ $row['work_order_item_id'] ?? '' }}">
                        <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" placeholder="{{ __('الوصف') }}" required maxlength="255" class="col-span-4 md:col-span-6 {{ $cls }}">
                        <input name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" placeholder="{{ __('الوحدة') }}" maxlength="30" class="col-span-2 {{ $cls }}">
                        <input type="number" step="0.001" min="0.001" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" placeholder="{{ __('الكمية') }}" required class="col-span-1 md:col-span-3 {{ $cls }}">
                        <button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>
                    </div>
                @endforeach
            </div>
        </div>

        <x-custom-fields entity="delivery_note" :model="$note" />

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ route('facility.deliveries.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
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
        row.innerHTML = '<input type="hidden" name="items[' + next + '][work_order_item_id]" value="">' +
            '<input name="items[' + next + '][description]" placeholder="' + ph.d + '" required maxlength="255" class="col-span-4 md:col-span-6 ' + cls + '">' +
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

    var clientSel = document.getElementById('clientSelect');
    var phoneInp = document.getElementById('clientPhone');
    clientSel.addEventListener('change', function () {
        var opt = clientSel.options[clientSel.selectedIndex];
        if (opt && opt.dataset.phone) phoneInp.value = opt.dataset.phone;
    });
})();
</script>
@endsection

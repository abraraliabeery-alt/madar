@extends('facility.layouts.app')

@section('title', $rfq->number)

@section('content')
@php
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit');
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
@endphp
<div class="p-4 md:p-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $rfq->number }} — {{ $rfq->title }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الحالة') }}: <strong>{{ $rfq->statusLabel() }}</strong>
                @if($rfq->due_date) · {{ __('آخر موعد') }}: {{ $rfq->due_date->format('Y-m-d') }}@endif
                @if($rfq->purchaseOrder) · {{ __('أمر الشراء') }}: <a href="{{ route('facility.procurement.show', $rfq->purchaseOrder) }}" class="text-indigo-600 hover:underline">{{ $rfq->purchaseOrder->reference }}</a>@endif
            </p>
        </div>
        @if($canEdit && $rfq->status === 'open')
        <form method="POST" action="{{ route('facility.rfqs.cancel', $rfq) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إلغاء الطلب؟')) }})">
            @csrf
            <button class="px-4 py-2 bg-white border border-red-200 text-red-600 rounded-lg text-sm">{{ __('إلغاء الطلب') }}</button>
        </form>
        @endif
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 text-sm">{{ $errors->first() }}</div>@endif

    {{-- Comparison: one column per supplier, cheapest first --}}
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('البند') }}</th>
                    <th class="px-4 py-3">{{ __('الكمية') }}</th>
                    @foreach($quotes as $q)
                    <th class="px-4 py-3 {{ $q->id === $bestQuoteId ? 'bg-green-50 text-green-800' : '' }}">
                        {{ $q->supplier?->name }}
                        @if($q->id === $rfq->awarded_quote_id)<span class="ms-1 text-xs px-2 py-0.5 rounded-full bg-indigo-600 text-white">{{ __('الفائز') }}</span>@endif
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach($rfq->items as $item)
                <tr>
                    <td class="px-4 py-3">{{ $item->description }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $fmt($item->quantity) }} {{ $item->unit }}</td>
                    @foreach($quotes as $q)
                    @php $price = $prices[$item->id][$q->id] ?? null; @endphp
                    <td class="px-4 py-3 {{ $price !== null && $price == ($bestLine[$item->id] ?? null) ? 'font-bold text-green-700' : '' }}">{{ $price !== null ? number_format($price, 2) : '—' }}</td>
                    @endforeach
                </tr>
                @endforeach
                @if($quotes->isNotEmpty())
                <tr class="bg-gray-50"><td class="px-4 py-2" colspan="2">{{ __('قبل الضريبة') }}</td>@foreach($quotes as $q)<td class="px-4 py-2">{{ number_format($q->subtotal, 2) }}</td>@endforeach</tr>
                <tr class="bg-gray-50"><td class="px-4 py-2" colspan="2">{{ __('الضريبة') }}</td>@foreach($quotes as $q)<td class="px-4 py-2">{{ number_format($q->tax_amount, 2) }} ({{ $fmt($q->tax_rate) }}%)</td>@endforeach</tr>
                <tr class="bg-gray-50 font-bold"><td class="px-4 py-2" colspan="2">{{ __('الإجمالي') }}</td>@foreach($quotes as $q)<td class="px-4 py-2 {{ $q->id === $bestQuoteId ? 'text-green-700' : '' }}">{{ number_format($q->total, 2) }}</td>@endforeach</tr>
                <tr><td class="px-4 py-2 text-gray-500" colspan="2">{{ __('مدة التوريد / صلاحية العرض') }}</td>@foreach($quotes as $q)<td class="px-4 py-2 text-gray-600">{{ $q->delivery_days !== null ? $q->delivery_days . ' ' . __('يوم') : '—' }} / {{ $q->valid_until?->format('Y-m-d') ?? '—' }}</td>@endforeach</tr>
                @if($canEdit && $rfq->status === 'open')
                <tr><td colspan="2"></td>@foreach($quotes as $q)<td class="px-4 py-3">
                    <form method="POST" action="{{ route('facility.rfqs.award', $rfq) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('الترسية على هذا المورد وإنشاء أمر شراء؟')) }})">
                        @csrf
                        <input type="hidden" name="quote_id" value="{{ $q->id }}">
                        <button class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold">{{ __('ترسية') }}</button>
                    </form>
                </td>@endforeach</tr>
                @endif
                @endif
            </tbody>
        </table>
        @if($quotes->isEmpty())<p class="p-4 text-gray-500 text-sm">{{ __('لم تسجل عروض بعد') }}</p>@endif
    </div>

    @if($canEdit && $rfq->status === 'open')
    <form method="POST" action="{{ route('facility.rfqs.quotes.store', $rfq) }}" class="bg-white rounded-lg shadow-sm p-5">
        @csrf
        <h2 class="font-bold text-gray-700 mb-4">{{ __('تسجيل عرض مورد') }}</h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('المورد') }}</label>
                <select name="supplier_id" required class="w-full rounded-lg border-gray-300 text-sm">
                    @foreach($quotes as $q)<option value="{{ $q->supplier_id }}">{{ $q->supplier?->name }} ({{ __('تحديث') }})</option>@endforeach
                    @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach
                </select>
                <a href="{{ route('facility.suppliers.index') }}" class="text-xs text-indigo-600 hover:underline">{{ __('إضافة مورد للسجل') }}</a></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('الضريبة %') }}</label>
                <input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', 15) }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('مدة التوريد (يوم)') }}</label>
                <input type="number" min="0" name="delivery_days" value="{{ old('delivery_days') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('صلاحية العرض حتى') }}</label>
                <input type="date" name="valid_until" value="{{ old('valid_until') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
        </div>
        <div class="space-y-2 mb-4">
            @foreach($rfq->items as $item)
            <div class="grid grid-cols-2 md:grid-cols-12 gap-2 items-center">
                <span class="col-span-2 md:col-span-8 text-sm">{{ $item->description }} — {{ $fmt($item->quantity) }} {{ $item->unit }}</span>
                <input type="number" step="0.0001" min="0" name="prices[{{ $item->id }}]" value="{{ old('prices.' . $item->id) }}" required placeholder="{{ __('سعر الوحدة') }}" class="col-span-2 md:col-span-4 rounded-lg border-gray-300 text-sm">
            </div>
            @endforeach
        </div>
        <input name="notes" value="{{ old('notes') }}" placeholder="{{ __('ملاحظات المورد') }}" class="w-full rounded-lg border-gray-300 text-sm mb-4">
        <button class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ العرض') }}</button>
    </form>
    @endif
</div>
@endsection

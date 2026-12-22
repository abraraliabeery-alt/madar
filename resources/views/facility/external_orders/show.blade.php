@extends('facility.layouts.app')

@section('title', $order->number)

@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    $badge = fn ($s) => match($s) { 'sent' => 'bg-blue-50 text-blue-700', 'accepted' => 'bg-indigo-50 text-indigo-700', 'rejected' => 'bg-red-50 text-red-700', 'in_production' => 'bg-amber-50 text-amber-700', 'ready' => 'bg-teal-50 text-teal-700', 'delivered' => 'bg-green-50 text-green-700', 'cancelled' => 'bg-gray-100 text-gray-500', default => 'bg-gray-100 text-gray-600' };
    $canPartner = $order->isPartner($facility->id) && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.factory');
    $canRequester = $order->isRequester($facility->id) && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit');
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">{{ __('طلب تصنيع خارجي') }} {{ $order->number }}</h1>
        <span class="px-3 py-1 rounded text-sm {{ $badge($order->status) }}">{{ $order->statusLabel() }}</span>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
        <div><span class="text-gray-500">{{ __('الطالب') }}:</span> <strong>{{ $order->requester?->name }}</strong></div>
        <div><span class="text-gray-500">{{ __('المصنع') }}:</span> <strong>{{ $order->partner?->name }}</strong></div>
        <div><span class="text-gray-500">{{ __('العميل') }}:</span> {{ $order->client_name ?: '—' }}</div>
        <div><span class="text-gray-500">{{ __('المشروع') }}:</span> {{ ($order->project?->translations->firstWhere('locale', app()->getLocale()) ?? $order->project?->translations->first())?->title ?? '—' }}</div>
        <div><span class="text-gray-500">{{ __('المبلغ المتفق عليه') }}:</span> {{ $order->agreed_total !== null ? number_format((float) $order->agreed_total, 2) . ' ' . __('ر.س') : '—' }}</div>
        <div><span class="text-gray-500">{{ __('الاستحقاق') }}:</span> {{ $order->due_date?->toDateString() ?? '—' }}</div>
        @if($order->partner_note)<div class="md:col-span-2"><span class="text-gray-500">{{ __('ملاحظة المصنع') }}:</span> {{ $order->partner_note }}</div>@endif
        @if($order->description)<div class="md:col-span-2"><span class="text-gray-500">{{ __('الوصف') }}:</span> {{ $order->description }}</div>@endif
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600"><tr><th class="px-4 py-3">{{ __('البند') }}</th><th class="px-4 py-3">{{ __('الوحدة') }}</th><th class="px-4 py-3">{{ __('الكمية') }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($order->items ?? [] as $item)
                    <tr><td class="px-4 py-3 font-semibold">{{ $item['description'] }}</td><td class="px-4 py-3">{{ $item['unit'] ?? '—' }}</td><td class="px-4 py-3">{{ $fmt($item['quantity']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($canPartner && $order->status === 'sent')
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الرد على الطلب') }}</h2>
            <form method="POST" action="{{ route('facility.external-orders.respond', $order) }}" class="flex flex-wrap gap-3 items-end">
                @csrf
                <input name="partner_note" maxlength="1000" placeholder="{{ __('ملاحظة للطالب (اختياري)') }}" class="flex-1 min-w-60 px-3 py-2 border border-gray-300 rounded-lg">
                <button name="decision" value="accept" class="px-5 py-2 bg-green-600 text-white rounded-lg text-sm font-semibold">{{ __('قبول') }}</button>
                <button name="decision" value="reject" class="px-5 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold">{{ __('رفض') }}</button>
            </form>
        </div>
    @endif

    @if($canPartner && isset(\App\Models\ExternalWorkOrder::PARTNER_FLOW[$order->status]))
        <form method="POST" action="{{ route('facility.external-orders.advance', $order) }}" class="inline">
            @csrf
            <button class="px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold">
                {{ $order->status === 'accepted' ? __('بدء الإنتاج') : __('الإنتاج جاهز للتسليم') }}
            </button>
        </form>
    @endif

    @if($canRequester && $order->status === 'ready')
        <form method="POST" action="{{ route('facility.external-orders.receive', $order) }}" class="inline">
            @csrf
            <button class="px-5 py-2 bg-green-600 text-white rounded-lg text-sm font-semibold">{{ __('تأكيد الاستلام') }}</button>
        </form>
    @endif

    @if($canRequester && in_array($order->status, ['sent', 'accepted'], true))
        <form method="POST" action="{{ route('facility.external-orders.cancel', $order) }}" class="inline" onsubmit="return confirm('{{ __('إلغاء الطلب؟') }}')">
            @csrf
            <button class="px-5 py-2 bg-gray-100 text-gray-700 rounded-lg text-sm">{{ __('إلغاء الطلب') }}</button>
        </form>
    @endif
</div>
@endsection

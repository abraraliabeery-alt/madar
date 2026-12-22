@extends('facility.layouts.app')

@section('title', $order->number)

@php
    $projectName = $order->projectTitle();
    $danger = ['cancel'];
    $canManage = \App\Support\FacilityAccess::can(auth()->user(), 'install.manage');
@endphp

@section('content')
<div class="p-6 max-w-5xl">
    <div class="flex items-start justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $order->number }} — {{ $order->title }} <x-audit-link :model="$order" class="text-xs font-normal tone-muted ms-2" /></h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الحالة') }}: <strong>{{ $order->statusLabel() }}</strong></p>
        </div>
        <div class="flex gap-2">
            @if($order->isEditable() && $canManage)
                <a href="{{ route('facility.installations.edit', $order) }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold hover:bg-gray-50">{{ __('تعديل') }}</a>
            @endif
            <a href="{{ route('facility.installations.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('القائمة') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm space-y-2">
            <div class="flex justify-between"><span class="text-gray-500">{{ __('العميل') }}</span><span>{{ $order->client_name ?: '—' }}@if($order->client_phone) · <span dir="ltr">{{ $order->client_phone }}</span>@endif</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('عنوان الموقع') }}</span><span>{{ $order->site_address ?: '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('أمر العمل') }}</span>
                <span>@if($order->workOrder)<a class="text-indigo-600 hover:underline" href="{{ route('facility.workorders.show', $order->workOrder) }}">{{ $order->workOrder->number }}</a>@else — @endif</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('المشروع') }}</span><span>{{ $projectName ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('الفني المسؤول') }}</span><span>{{ $order->assignee?->name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('تاريخ التركيب') }}</span><span>{{ $order->scheduled_date?->format('Y-m-d') ?? '—' }}</span></div>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm">
            <div class="text-gray-500 mb-1">{{ __('الوصف') }}</div>
            <p class="text-gray-800 whitespace-pre-line">{{ $order->description ?: '—' }}</p>
        </div>
    </div>

    <x-custom-fields-view :model="$order" />

    @if(count($actions))
        <form method="POST" action="{{ route('facility.installations.transition', $order) }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
            @csrf
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الإجراء التالي') }}</h2>
            <textarea name="note" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg mb-3" placeholder="{{ __('ملاحظة أو سبب (إلزامي عند الإلغاء)') }}"></textarea>
            <div class="flex flex-wrap gap-2">
                @foreach($actions as $a)
                    <button type="submit" name="action" value="{{ $a }}" class="px-4 py-2 rounded-lg text-sm font-semibold {{ in_array($a, $danger, true) ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">{{ \App\Services\InstallationOrderService::label($a) }}</button>
                @endforeach
            </div>
        </form>
    @endif

    <div class="bg-white rounded-lg shadow-sm p-5">
        <h2 class="font-bold text-gray-700 mb-3">{{ __('سجل الحركة') }}</h2>
        <ul class="space-y-3 text-sm">
            @foreach($order->events->reverse() as $e)
                <li class="border-r-2 border-indigo-200 pr-3">
                    <div class="font-semibold text-gray-800">{{ $e->action === 'created' ? __('إنشاء الطلب') : \App\Services\InstallationOrderService::label($e->action) }}
                        <span class="text-xs font-normal text-gray-500">→ {{ __(\App\Models\InstallationOrder::STATUSES[$e->to_status] ?? $e->to_status) }}</span></div>
                    <div class="text-xs text-gray-500">{{ $e->user?->name ?? '—' }} · {{ $e->created_at?->format('Y-m-d H:i') }}</div>
                    @if($e->note)<div class="text-gray-600 mt-1">{{ $e->note }}</div>@endif
                </li>
            @endforeach
        </ul>
    </div>

    @if($order->status === 'draft' && $canManage)
        <form method="POST" action="{{ route('facility.installations.destroy', $order) }}" class="mt-4" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المسودة؟')) }})">
            @csrf @method('DELETE')
            <button class="text-sm text-red-600 hover:underline">{{ __('حذف المسودة') }}</button>
        </form>
    @endif
</div>
@endsection

@extends('facility.layouts.app')

@section('title', $note->number)

@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.') ?: '0';
    $danger = ['cancel'];
    $canManage = \App\Support\FacilityAccess::can(auth()->user(), 'deliveries.manage');
@endphp

@section('content')
<div class="p-6 max-w-5xl">
    <div class="flex items-start justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $note->number }} <x-audit-link :model="$note" class="text-xs font-normal tone-muted ms-2" /></h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الحالة') }}: <strong>{{ $note->statusLabel() }}</strong></p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('facility.deliveries.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('القائمة') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-lg shadow-sm p-5 text-sm space-y-2 mb-6">
        <div class="flex justify-between"><span class="text-gray-500">{{ __('العميل') }}</span><span>{{ $note->client_name ?: '—' }}@if($note->client_phone) · <span dir="ltr">{{ $note->client_phone }}</span>@endif</span></div>
        <div class="flex justify-between"><span class="text-gray-500">{{ __('العنوان') }}</span><span>{{ $note->address ?: '—' }}</span></div>
        <div class="flex justify-between"><span class="text-gray-500">{{ __('أمر العمل') }}</span>
            <span>@if($note->workOrder)<a class="text-indigo-600 hover:underline" href="{{ route('facility.workorders.show', $note->workOrder) }}">{{ $note->workOrder->number }}</a>@else — @endif</span></div>
        <div class="flex justify-between"><span class="text-gray-500">{{ __('السائق والمركبة') }}</span><span>{{ $note->driver_name ?: '—' }}@if($note->vehicle_no) · <span dir="ltr">{{ $note->vehicle_no }}</span>@endif</span></div>
        @if($note->received_by)<div class="flex justify-between"><span class="text-gray-500">{{ __('استلمها') }}</span><span>{{ $note->received_by }} · {{ $note->delivered_at?->format('Y-m-d H:i') }}</span></div>@endif
    </div>

    <x-custom-fields-view :model="$note" />

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr><th class="px-4 py-3">{{ __('البند') }}</th><th class="px-4 py-3">{{ __('الكمية') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($note->items as $item)
                    <tr><td class="px-4 py-3 font-semibold text-gray-800">{{ $item->description }}</td><td class="px-4 py-3">{{ $fmt($item->quantity) }} {{ $item->unit }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if(count($actions))
        <form method="POST" action="{{ route('facility.deliveries.transition', $note) }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
            @csrf
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الإجراء التالي') }}</h2>
            @if(in_array('deliver', $actions, true))
                <input name="received_by" maxlength="255" aria-label="{{ __('اسم المستلم') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg mb-3" placeholder="{{ __('اسم المستلم') }}">
            @endif
            <textarea name="note" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg mb-3" placeholder="{{ __('ملاحظة أو سبب') }}"></textarea>
            <div class="flex flex-wrap gap-2">
                @foreach($actions as $a)
                    <button type="submit" name="action" value="{{ $a }}" class="px-4 py-2 rounded-lg text-sm font-semibold {{ in_array($a, $danger, true) ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">{{ \App\Services\DeliveryNoteService::label($a) }}</button>
                @endforeach
            </div>
        </form>
    @endif

    <div class="bg-white rounded-lg shadow-sm p-5">
        <h2 class="font-bold text-gray-700 mb-3">{{ __('سجل الحركة') }}</h2>
        <ul class="space-y-3 text-sm">
            @foreach($note->events->reverse() as $e)
                <li class="border-r-2 border-indigo-200 pr-3">
                    <div class="font-semibold text-gray-800">{{ $e->action === 'created' ? __('إنشاء الطلب') : \App\Services\DeliveryNoteService::label($e->action) }}
                        <span class="text-xs font-normal text-gray-500">→ {{ __(\App\Models\DeliveryNote::STATUSES[$e->to_status] ?? $e->to_status) }}</span></div>
                    <div class="text-xs text-gray-500">{{ $e->user?->name ?? '—' }} · {{ $e->created_at?->format('Y-m-d H:i') }}</div>
                    @if($e->note)<div class="text-gray-600 mt-1">{{ $e->note }}</div>@endif
                </li>
            @endforeach
        </ul>
    </div>

    @if($note->status === 'draft' && $canManage)
        <form method="POST" action="{{ route('facility.deliveries.destroy', $note) }}" class="mt-4" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المسودة؟')) }})">
            @csrf @method('DELETE')
            <button class="text-sm text-red-600 hover:underline">{{ __('حذف المسودة') }}</button>
        </form>
    @endif
</div>
@endsection

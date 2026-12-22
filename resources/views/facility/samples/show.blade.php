@extends('facility.layouts.app')

@section('title', $sample->number)

@php
    $projectName = $sample->project ? (($sample->project->translations->firstWhere('locale', app()->getLocale()) ?? $sample->project->translations->first())?->title ?? (__('مشروع #') . $sample->project->id)) : null;
    $danger = ['finance_reject', 'customer_reject'];
    $needsNote = collect(\App\Services\SampleOrderService::ACTIONS)->filter(fn ($a) => $a[4])->keys()->all();
@endphp

@section('content')
<div class="p-6 max-w-5xl">
    <div class="flex items-start justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $sample->number }} — {{ $sample->title }} <x-audit-link :model="$sample" class="text-xs font-normal tone-muted ms-2" /></h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الحالة') }}: <strong>{{ $sample->statusLabel() }}</strong></p>
        </div>
        <div class="flex gap-2">
            @if($sample->isEditable() && \App\Support\FacilityAccess::can(auth()->user(), 'samples.edit'))
                <a href="{{ route('facility.samples.edit', $sample) }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold hover:bg-gray-50">{{ __('تعديل') }}</a>
            @endif
            @if(in_array($sample->status, ['approved', 'closed'], true) && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit'))
                <a href="{{ route('facility.workorders.create', ['sample' => $sample->id]) }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('إنشاء أمر عمل من العينة') }}</a>
            @endif
            <a href="{{ route('facility.samples.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('القائمة') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm space-y-2">
            <div class="flex justify-between"><span class="text-gray-500">{{ __('العميل') }}</span><span>{{ $sample->client_name ?: ($sample->lead?->name ?? '—') }}@if($sample->client_phone) · <span dir="ltr">{{ $sample->client_phone }}</span>@endif</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('المشروع') }}</span><span>{{ $projectName ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('طلبها') }}</span><span>{{ $sample->requester?->name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('المسؤول عن التنفيذ') }}</span><span>{{ $sample->assignee?->name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('تاريخ الاستحقاق') }}</span><span>{{ $sample->due_date?->format('Y-m-d') ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('النوع') }}</span><span>{{ $sample->is_free ? __('مجانية') : __('مدفوعة') . ' — ' . number_format((float) $sample->cost, 2) . ' ' . __('ر.س') }}</span></div>
            @if($sampleImage = $sample->imageUrl())
                <div class="pt-2"><a href="{{ $sampleImage }}" target="_blank" rel="noopener"><img src="{{ $sampleImage }}" alt="{{ $sample->title }}" class="w-full max-h-64 object-contain rounded-lg border border-gray-200 bg-gray-50"></a></div>
            @endif
            @if($sample->invoice)
                <div class="flex justify-between"><span class="text-gray-500">{{ __('فاتورة العينة') }}</span>
                    <a class="text-indigo-600 hover:underline" href="{{ route('facility.invoices.show', $sample->invoice) }}">{{ $sample->invoice->invoice_number }} · {{ number_format((float) $sample->invoice->net_amount, 2) }} {{ __('ر.س') }}</a></div>
            @endif
        </div>
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm">
            <div class="text-gray-500 mb-1">{{ __('الوصف') }}</div>
            <p class="text-gray-800 whitespace-pre-line">{{ $sample->description ?: '—' }}</p>
        </div>
    </div>

    <x-custom-fields-view :model="$sample" />

    @if(count($actions))
        <form method="POST" action="{{ route('facility.samples.transition', $sample) }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
            @csrf
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الإجراء التالي') }}</h2>
            <textarea name="note" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg mb-3" placeholder="{{ __('ملاحظة أو سبب (إلزامي عند الرفض أو طلب التعديل)') }}"></textarea>
            <div class="flex flex-wrap gap-2">
                @foreach($actions as $a)
                    <button type="submit" name="action" value="{{ $a }}" class="px-4 py-2 rounded-lg text-sm font-semibold {{ in_array($a, $danger, true) ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">{{ \App\Services\SampleOrderService::label($a) }}</button>
                @endforeach
            </div>
        </form>
    @endif

    <div class="bg-white rounded-lg shadow-sm p-5">
        <h2 class="font-bold text-gray-700 mb-3">{{ __('سجل الحركة') }}</h2>
        <ul class="space-y-3 text-sm">
            @foreach($sample->events->reverse() as $e)
                <li class="border-r-2 border-indigo-200 pr-3">
                    <div class="font-semibold text-gray-800">{{ $e->action === 'created' ? __('إنشاء الطلب') : \App\Services\SampleOrderService::label($e->action) }}
                        <span class="text-xs font-normal text-gray-500">→ {{ __(\App\Models\SampleOrder::STATUSES[$e->to_status] ?? $e->to_status) }}</span></div>
                    <div class="text-xs text-gray-500">{{ $e->user?->name ?? '—' }} · {{ $e->created_at?->format('Y-m-d H:i') }}</div>
                    @if($e->note)<div class="text-gray-600 mt-1">{{ $e->note }}</div>@endif
                </li>
            @endforeach
        </ul>
    </div>

    @if($sample->status === 'draft' && \App\Support\FacilityAccess::can(auth()->user(), 'samples.edit'))
        <form method="POST" action="{{ route('facility.samples.destroy', $sample) }}" class="mt-4" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المسودة؟')) }})">
            @csrf @method('DELETE')
            <button class="text-sm text-red-600 hover:underline">{{ __('حذف المسودة') }}</button>
        </form>
    @endif
</div>
@endsection

@extends('facility.layouts.app')

@section('title', __('جرد فعلي') . ' #' . $count->id)

@php
    $qty = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $draft = $count->status === 'draft' && \App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit');
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <a href="{{ route('facility.warehouses.index', ['warehouse' => $count->warehouse_id ?? 'main']) }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ __('المستودعات') }}</a>
    <h1 class="text-2xl font-bold mb-1">{{ __('جرد فعلي') }} #{{ $count->id }}</h1>
    <p class="text-sm mb-6">{{ $count->warehouse ? $count->warehouse->code . ' — ' . $count->warehouse->tr('name') : __('المستودع الرئيسي') }} · {{ $count->count_date->format('Y-m-d') }} · {{ \App\Support\SiteLabels::status($count->status) }}</p>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('facility.warehouses.counts.update', $count) }}">
        @csrf @method('PUT')
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-4">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th>{{ __('الرصيد الدفتري') }}</th><th>{{ __('الكمية الفعلية') }}</th><th>{{ __('الفرق') }}</th></tr></thead>
                <tbody>
                @foreach($count->lines as $l)
                    <tr>
                        <td>{{ $l->description }}</td><td>{{ $l->unit }}</td><td>{{ $qty($l->system_qty) }}</td>
                        <td>@if($draft)<input type="number" step="0.001" min="0" name="lines[{{ $l->id }}][counted_qty]" value="{{ $qty($l->counted_qty) }}" style="width:8rem">@else{{ $qty($l->counted_qty) }}@endif</td>
                        <td class="{{ $l->difference ? 'tone-text font-semibold' : '' }}" dir="ltr" style="text-align:start">{{ $l->difference === null ? '—' : ($l->difference > 0 ? '+' : '') . $qty($l->difference) }}</td>
                    </tr>
                @endforeach
                @if($draft)
                    @for($i = 0; $i < 3; $i++)
                        <tr><td><input name="new[{{ $i }}][description]" placeholder="{{ __('صنف موجود فعليا وغير مسجل') }}" class="w-full"></td><td><input name="new[{{ $i }}][unit]" style="width:5rem"></td><td>0</td><td><input type="number" step="0.001" min="0" name="new[{{ $i }}][counted_qty]" style="width:8rem"></td><td></td></tr>
                    @endfor
                @endif
                </tbody>
            </table>
        </div>
        @if($draft)
            <div class="flex gap-2">
                <button class="btn btn-outline-primary"><i class="fas fa-save me-1"></i>{{ __('حفظ') }}</button>
                <button name="post" value="1" class="btn btn-primary" onclick="return confirm(@js(__('الترحيل يسوي الفروقات بحركات وارد/صادر ويقفل الجرد. الأصناف التي لم تدخل لها كمية تترك دون تسوية. هل تريد المتابعة؟')))"><i class="fas fa-check-double me-1"></i>{{ __('حفظ وترحيل الفروقات') }}</button>
            </div>
        @endif
    </form>
</div>
@endsection

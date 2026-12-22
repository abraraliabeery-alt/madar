@extends('facility.layouts.app')

@section('title', __('تقرير ضريبة التصرفات العقارية'))

@php $fmt = fn ($v) => number_format((float) $v, 2); $t = $report['totals']; @endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('تقرير ضريبة التصرفات العقارية') }}</h1>
            <p class="text-sm">{{ __('5% من قيمة التصرف، مستقلة عن ضريبة القيمة المضافة. المسكن الأول للمواطن معفى حتى مليون ريال. تسدد لهيئة الزكاة والضريبة والجمارك قبل الإفراغ.') }}</p>
        </div>
        <form method="GET" class="flex gap-2 items-end">
            <div><label class="text-xs">{{ __('من') }}</label><input type="date" name="from" value="{{ $from }}"></div>
            <div><label class="text-xs">{{ __('إلى') }}</label><input type="date" name="to" value="{{ $to }}"></div>
            <button class="btn btn-primary btn-sm">{{ __('عرض') }}</button>
            <a href="{{ route('facility.accounting.real-estate.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('المشاريع') }}</a>
        </form>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('قيمة التصرفات') }}</div><div class="text-lg font-bold">{{ $fmt($t['price']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('إعفاء المسكن الأول') }}</div><div class="text-lg font-bold">{{ $fmt($t['exemption']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('الخاضع للضريبة') }}</div><div class="text-lg font-bold">{{ $fmt($t['taxable']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('الضريبة') }}</div><div class="text-lg font-bold">{{ $fmt($t['rett']) }}</div><div class="text-xs tone-muted">{{ __('على المشتري') }} {{ $fmt($t['by_buyer']) }} · {{ __('على البائع') }} {{ $fmt($t['by_seller']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('المسدد للهيئة') }}</div><div class="text-lg font-bold">{{ $fmt($t['paid']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('غير المسدد') }}</div><div class="text-lg font-bold">{{ $fmt($t['unpaid']) }}</div></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العقد') }}</th><th>{{ __('المشروع / الوحدة') }}</th><th>{{ __('المشتري') }}</th><th>{{ __('الهوية') }}</th><th>{{ __('القيمة') }}</th><th>{{ __('الإعفاء') }}</th><th>{{ __('الضريبة') }}</th><th>{{ __('يتحملها') }}</th><th>{{ __('تاريخ السداد') }}</th></tr></thead>
            <tbody>
            @forelse($report['sales'] as $s)
                <tr>
                    <td>{{ $s->sale_date->toDateString() }}</td>
                    <td>{{ $s->contract_number }}</td>
                    <td>{{ $s->project?->code }} / {{ $s->unit?->label }}</td>
                    <td>{{ $s->buyer_name }}@if($s->first_home) <span class="badge bg-success">{{ __('مسكن أول') }}</span>@endif</td>
                    <td>{{ $s->buyer_id_number }}</td>
                    <td>{{ $fmt($s->price) }}</td>
                    <td>{{ $fmt($s->rett_exemption) }}</td>
                    <td>{{ $fmt($s->rett_amount) }}</td>
                    <td>{{ $s->rett_borne_by === 'seller' ? __('البائع') : __('المشتري') }}</td>
                    <td>{{ $s->rett_paid_at?->toDateString() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center tone-muted py-4">{{ __('لا توجد تصرفات في الفترة') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

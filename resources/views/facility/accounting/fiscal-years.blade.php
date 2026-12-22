@extends('facility.layouts.app')

@section('title', __('السنوات المالية والإقفال'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $accName = fn ($a) => $a->account_code . ' — ' . ($a->account_name ?: $a->account_name_ar);
    $current = $years->firstWhere('year', $selected);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('السنوات المالية والإقفال السنوي') }}</h1>
        <p class="text-sm">{{ __('الإقفال يرحل أرصدة الإيرادات والمصروفات إلى الأرباح المبقاة عبر ملخص الدخل، ويقفل فترات السنة، وتنتقل أرصدة الميزانية للسنة التالية.') }}</p>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('السنة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('صافي الربح عند الإقفال') }}</th><th>{{ __('قيد الإقفال') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
            <tbody>
            @foreach($years as $y)
                <tr class="{{ $y->year === $selected ? 'tone-soft' : '' }}">
                    <td class="font-semibold"><a href="{{ route('facility.accounting.fiscal-years.index', ['year' => $y->year]) }}">{{ $y->label }}</a></td>
                    <td>{{ $y->closed ? __('مقفلة') : __('مفتوحة') }}</td>
                    <td>{{ $y->record?->net_profit !== null && $y->closed ? $fmt($y->record->net_profit) : '—' }}</td>
                    <td>@if($y->record?->closingJournal)<a href="{{ route('facility.accounting.journals.show', $y->record->closingJournal) }}">{{ $y->record->closingJournal->number }}</a>@else — @endif</td>
                    <td class="flex gap-2">
                        @if($y->closed)
                            <form method="POST" action="{{ route('facility.accounting.fiscal-years.reopen', $y->year) }}" onsubmit="return confirm('{{ __('إعادة فتح السنة يعكس قيد الإقفال ويفتح فتراتها. متأكد؟') }}')">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('إعادة فتح') }}</button></form>
                        @else
                            <form method="POST" action="{{ route('facility.accounting.fiscal-years.close', $y->year) }}" onsubmit="return confirm('{{ __('إقفال السنة يرحل الأرباح ويقفل كل فتراتها. متأكد؟') }}')">@csrf<button class="btn btn-primary btn-sm"><i class="fas fa-lock me-1"></i>{{ __('إقفال السنة') }}</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-3">{{ __('نتيجة السنة') }} {{ optional($years->firstWhere('year', $selected))->label ?? $selected }}</h2>
            <div class="grid grid-cols-3 gap-3 text-sm mb-3">
                <div><div class="tone-muted">{{ __('الإيرادات') }}</div><div class="font-bold">{{ $fmt($pl['revenue']) }}</div></div>
                <div><div class="tone-muted">{{ __('التكاليف والمصروفات') }}</div><div class="font-bold">{{ $fmt($pl['expenses']) }}</div></div>
                <div><div class="tone-muted">{{ __('صافي الربح') }}</div><div class="font-bold">{{ $fmt($pl['net_profit']) }}</div></div>
            </div>
            <p class="text-xs tone-muted">{{ __('بعد الإقفال تظهر هذه النتيجة في حساب الأرباح المبقاة (3200)، وتبدأ السنة التالية بأرصدة إيرادات ومصروفات صفرية.') }}</p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-3">{{ __('أرصدة نهاية السنة المرحلة للسنة التالية') }}</h2>
            <div class="overflow-y-auto" style="max-height:320px">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th></tr></thead>
                <tbody>
                @forelse($carry as $r)
                    <tr><td>{{ $accName($r->account) }}</td><td>{{ $r->debit ? $fmt($r->debit) : '' }}</td><td>{{ $r->credit ? $fmt($r->credit) : '' }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center tone-muted py-4">—</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mt-6">
        <h2 class="font-bold mb-1">{{ __('الأرصدة الافتتاحية') }}</h2>
        <p class="text-xs tone-muted mb-3">{{ __('للشركة التي تبدأ على النظام: أدخل أرصدة الحسابات في تاريخ البداية. أي فرق يذهب إلى الحساب الوسيط للأرصدة الافتتاحية (3900).') }}</p>
        <form method="POST" action="{{ route('facility.accounting.fiscal-years.opening') }}">
            @csrf
            <div class="mb-3" style="max-width:220px"><label>{{ __('تاريخ الأرصدة') }}</label><input type="date" name="date" value="{{ old('date', now()->startOfYear()->toDateString()) }}" required class="w-full"></div>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th></tr></thead>
                <tbody>
                @for($i = 0; $i < 8; $i++)
                    <tr>
                        <td><select name="lines[{{ $i }}][account_id]" class="w-full"><option value="">—</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $accName($a) }}</option>@endforeach</select></td>
                        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" class="w-full"></td>
                        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" class="w-full"></td>
                    </tr>
                @endfor
                </tbody>
            </table>
            <button class="btn btn-primary mt-3"><i class="fas fa-check me-1"></i>{{ __('ترحيل الأرصدة الافتتاحية') }}</button>
        </form>
    </div>
</div>
@endsection

@extends('facility.layouts.app')

@section('title', __('إقرار الزكاة'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $posted = $assessment?->isPosted();
    $groups = [
        __('الإضافات') => \App\Services\ZakatService::ADDITIONS,
        __('صافي الربح') => \App\Services\ZakatService::PROFIT,
        __('الحسميات') => \App\Services\ZakatService::DEDUCTIONS,
    ];
    $pct = $assessment ? (float) $assessment->saudi_share_pct : \App\Services\ZakatService::ownershipPct($facility);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('إقرار الزكاة') }} {{ $year }}</h1>
            <p class="text-sm">{{ __('الوعاء الزكوي محسوب من دفاتر المنشأة وفق لائحة جباية الزكاة: الإضافات ناقصا الحسميات، ولا يقل عن صافي الربح المعدل. راجع البنود وعدلها قبل الترحيل.') }}</p>
        </div>
        <form method="GET" class="flex gap-2 items-end">
            <div><label class="text-sm">{{ __('السنة') }}</label><input type="number" name="year" value="{{ $year }}" class="border rounded px-2 py-1 w-28"></div>
            <button class="btn btn-outline-secondary btn-sm">{{ __('عرض') }}</button>
        </form>
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800">{{ session('error') }}</div>@endif

    <div class="grid md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="tone-muted text-sm">{{ __('الوعاء الزكوي') }}</div><div class="text-xl font-bold">{{ $fmt($calc['zakat_base']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="tone-muted text-sm">{{ __('الوعاء الخاضع (حصة السعوديين والخليجيين)') }}</div><div class="text-xl font-bold">{{ $fmt($calc['zakatable_base']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="tone-muted text-sm">{{ __('النسبة') }}</div><div class="text-xl font-bold">{{ rtrim(rtrim(number_format($calc['rate'] * 100, 4), '0'), '.') }}%</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="tone-muted text-sm">{{ __('الزكاة المستحقة') }}</div><div class="text-xl font-bold">{{ $fmt($calc['zakat_due']) }}</div></div>
    </div>

    <form method="POST" action="{{ route('facility.accounting.zakat.compute') }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
        @csrf
        <input type="hidden" name="year" value="{{ $year }}">
        <div class="grid md:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="text-sm">{{ __('أساس السنة') }}</label>
                <select name="method" class="w-full border rounded px-2 py-1" @disabled($posted)>
                    <option value="gregorian" @selected($method === 'gregorian')>{{ __('سنة ميلادية — 2.5775%') }}</option>
                    <option value="hijri" @selected($method === 'hijri')>{{ __('سنة هجرية — 2.5%') }}</option>
                </select>
            </div>
            <div>
                <label class="text-sm">{{ __('نسبة ملكية السعوديين والخليجيين %') }}</label>
                <input type="number" step="0.001" min="0" max="100" name="saudi_ownership_pct" value="{{ $pct }}" class="w-full border rounded px-2 py-1" @disabled($posted)>
                <p class="text-xs tone-muted mt-1">{{ __('حصة غير السعوديين تخضع لضريبة الدخل ولا تدخل في الزكاة.') }}</p>
            </div>
            <div>
                <label class="text-sm">{{ __('ملاحظات') }}</label>
                <input type="text" name="notes" value="{{ $assessment?->notes }}" class="w-full border rounded px-2 py-1" @disabled($posted)>
            </div>
        </div>

        <table class="w-full text-sm">
            <thead><tr><th class="text-start">{{ __('البند') }}</th><th>{{ __('من الدفاتر') }}</th><th>{{ __('القيمة المعتمدة (اتركه فارغا لاعتماد الدفاتر)') }}</th></tr></thead>
            <tbody>
            @foreach($groups as $title => $keys)
                <tr><td colspan="3" class="font-bold pt-3">{{ $title }}</td></tr>
                @foreach($keys as $k)
                    <tr>
                        <td>{{ $labels[$k] }}</td>
                        <td class="text-center">{{ $fmt($ledger[$k] ?? 0) }}</td>
                        <td><input type="number" step="0.01" name="overrides[{{ $k }}]" value="{{ $assessment?->overrides[$k] ?? '' }}" placeholder="{{ $fmt($ledger[$k] ?? 0) }}" class="w-full border rounded px-2 py-1" @disabled($posted)></td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="border-t"><td class="font-semibold pt-3">{{ __('صافي الربح المعدل') }}</td><td></td><td class="font-semibold">{{ $fmt($calc['adjusted_net_profit']) }}</td></tr>
            <tr><td>{{ __('التمويل طويل الأجل المضاف (بحدود الحسميات)') }}</td><td></td><td>{{ $fmt($calc['financing_added']) }}</td></tr>
            <tr><td>{{ __('مجموع الإضافات') }}</td><td></td><td>{{ $fmt($calc['additions_total']) }}</td></tr>
            <tr><td>{{ __('مجموع الحسميات') }}</td><td></td><td>{{ $fmt($calc['deductions_total']) }}</td></tr>
            </tbody>
        </table>
        <p class="text-xs tone-muted mt-3">{{ __('العقارات قيد التطوير المعدة للبيع مخزون ولا تحسم. يحسم فقط ما يحتفظ به كأصل ثابت أو استثمار طويل الأجل.') }}</p>

        @unless($posted)
            <div class="mt-4"><button class="btn btn-primary">{{ $assessment ? __('إعادة الاحتساب وحفظ المسودة') : __('احتساب الزكاة وحفظ المسودة') }}</button></div>
        @endunless
    </form>

    @if($assessment)
        <div class="bg-white rounded-lg shadow-sm p-5 mb-6 flex flex-wrap gap-3 items-center">
            <span>{{ __('الحالة:') }} <strong>{{ $posted ? __('مرحل') : __('مسودة') }}</strong></span>
            @if($posted && $assessment->journal)
                <a href="{{ route('facility.accounting.journals.show', $assessment->journal) }}">{{ __('القيد') }} {{ $assessment->journal->number }}</a>
                <form method="POST" action="{{ route('facility.accounting.zakat.unpost', $assessment) }}" onsubmit="return confirm('{{ __('سيعكس قيد الزكاة ويعود الإقرار مسودة. متابعة؟') }}')">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('عكس الترحيل') }}</button></form>
            @elseif(!$posted)
                <form method="POST" action="{{ route('facility.accounting.zakat.post', $assessment) }}" onsubmit="return confirm('{{ __('سيرحل قيد: من ح/ مصروف الزكاة إلى ح/ الزكاة المستحقة بتاريخ نهاية السنة. متابعة؟') }}')">@csrf<button class="btn btn-primary btn-sm">{{ __('ترحيل قيد الزكاة') }}</button></form>
            @endif
            <a href="{{ route('facility.accounting.zakat.export', $assessment) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-csv me-1"></i>{{ __('تصدير CSV') }}</a>
        </div>
    @endif

    @if($history->isNotEmpty())
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('السنة') }}</th><th>{{ __('الوعاء') }}</th><th>{{ __('الزكاة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @foreach($history as $h)
                    <tr><td><a href="{{ route('facility.accounting.zakat.index', ['year' => $h->fiscal_year]) }}">{{ $h->fiscal_year }}</a></td><td>{{ $fmt($h->zakat_base) }}</td><td>{{ $fmt($h->zakat_due) }}</td><td>{{ $h->isPosted() ? __('مرحل') : __('مسودة') }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

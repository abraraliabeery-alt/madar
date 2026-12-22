@extends('facility.layouts.app')

@section('title', __('التدفق النقدي المتوقع'))

<?php
    $fmt = fn ($v) => number_format((float) $v, 0);
    $f = $forecast;
    $monthName = fn ($k) => \Carbon\Carbon::createFromFormat('Y-m-d', $k . '-01')->locale(app()->getLocale())->translatedFormat('M Y');
?>

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('التدفق النقدي المتوقع') }}</h1>
            <p class="text-sm">{{ __('من رصيد الصندوق والبنوك اليوم: تحصيل الفواتير القائمة والمستخلصات القادمة من المشاريع، مقابل الموردين ومقاولي الباطن وباقي تكاليف المشاريع والرواتب.') }}</p>
        </div>
        <form method="GET" class="flex gap-2 items-end">
            <div><label class="text-xs">{{ __('عدد الأشهر') }}</label>
                <select name="months">@foreach([3, 6, 9, 12, 18, 24] as $m)<option value="{{ $m }}" @selected($months == $m)>{{ $m }}</option>@endforeach</select>
            </div>
            <div><label class="text-xs">{{ __('تأخر تحصيل المستخلص (شهر)') }}</label>
                <select name="lag">@foreach([0, 1, 2, 3] as $m)<option value="{{ $m }}" @selected($lag == $m)>{{ $m }}</option>@endforeach</select>
            </div>
            <button class="btn btn-outline-secondary btn-sm">{{ __('تحديث') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('النقد والبنوك اليوم') }}</p><p class="text-xl font-bold">{{ $fmt($f['opening']) }}</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('أدنى رصيد متوقع') }}</p><p class="text-xl font-bold {{ $f['lowest'] < 0 ? 'tone-text' : '' }}">{{ $fmt($f['lowest']) }}</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:{{ $f['first_negative'] ? 'var(--brand-brown)' : 'var(--brand-border)' }}"><p class="text-xs tone-muted">{{ __('أول شهر بعجز') }}</p><p class="text-xl font-bold {{ $f['first_negative'] ? 'tone-text' : '' }}">@if($f['first_negative'])<i class="fas fa-triangle-exclamation ml-1"></i>{{ $monthName($f['first_negative']) }}@else{{ __('لا يوجد') }}@endif</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('الرواتب الشهرية') }}</p><p class="text-xl font-bold">{{ $fmt($f['payroll']) }}</p></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr>
                <th>{{ __('البند') }}</th>
                @foreach($f['months'] as $k)<th class="whitespace-nowrap">{{ $monthName($k) }}</th>@endforeach
            </tr></thead>
            <tbody>
                <tr class="font-semibold"><td>{{ __('الرصيد أول الشهر') }}</td>@foreach($f['months'] as $k)<td>{{ $fmt($f['summary'][$k]['opening']) }}</td>@endforeach</tr>
                @foreach($f['labels'] as $line => $label)
                    @if(collect($f['table'][$line])->contains(fn ($v) => $v != 0))
                    <tr>
                        <td><i class="fas {{ str_starts_with($line, 'in_') ? 'fa-arrow-down' : 'fa-arrow-up' }} ml-1 tone-muted"></i>{{ $label }}</td>
                        @foreach($f['months'] as $k)<td dir="ltr" style="text-align:start">{{ $f['table'][$line][$k] != 0 ? $fmt($f['table'][$line][$k]) : '—' }}</td>@endforeach
                    </tr>
                    @endif
                @endforeach
                <tr class="font-semibold"><td>{{ __('صافي الشهر') }}</td>@foreach($f['months'] as $k)<td dir="ltr" style="text-align:start" class="{{ $f['summary'][$k]['net'] < 0 ? 'tone-text' : '' }}">{{ $fmt($f['summary'][$k]['net']) }}</td>@endforeach</tr>
                <tr class="font-bold"><td>{{ __('الرصيد آخر الشهر') }}</td>@foreach($f['months'] as $k)<td dir="ltr" style="text-align:start" class="{{ $f['summary'][$k]['closing'] < 0 ? 'tone-text' : '' }}">{{ $fmt($f['summary'][$k]['closing']) }}</td>@endforeach</tr>
            </tbody>
        </table>
    </div>

    @if(!empty($f['projects']))
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <div class="p-4 pb-0"><h2 class="text-sm font-semibold">{{ __('المشاريع الداخلة في التوقع') }}</h2></div>
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('المشروع') }}</th><th>{{ __('نهاية متوقعة') }}</th><th>{{ __('قيمة لم تفوتر') }}</th><th>{{ __('تكاليف متبقية') }}</th></tr></thead>
            <tbody>
                @foreach($f['projects'] as $p)
                    <tr>
                        <td><a href="{{ route('facility.projects.commercial', [$p['project'], 'tab' => 'costs']) }}">{{ $p['project']->title ?: '#' . $p['project']->id }}</a></td>
                        <td>{{ $p['end']->format('Y-m-d') }}</td>
                        <td>{{ $fmt($p['unbilled']) }}</td>
                        <td>{{ $fmt($p['remaining_cost']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <p class="text-xs tone-muted">{{ __('الافتراضات: المستخلصات تتوزع بالتساوي حتى نهاية المشروع (آخر مرحلة في الجدول الزمني أو نهاية العقد) وتحصل بعد مدة التأخر المختارة، صافية من المحتجز ومعها الضريبة. المحتجز يرجع بعد سنة الضمان. باقي الميزانية (مواد ومعدات وأخرى) يصرف بالتساوي حتى نهاية المشروع، والعمالة داخلة في الرواتب. صافي ضريبة القيمة المضافة المستحقة للهيئة غير محسوب هنا.') }}</p>
</div>
@endsection

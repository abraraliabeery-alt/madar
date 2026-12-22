@extends('facility.layouts.app')

@section('title', __('إقرار ضريبة القيمة المضافة'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $labels = \App\Http\Controllers\Facility\AccountingControlsController::vatBoxLabels();
    $b = $r['boxes'];
    $isTotal = fn ($n) => in_array($n, [6, 12], true);
    $current = ['from' => $r['from'], 'to' => $r['to']];
    $ledgerOk = ($r['ledger']['output_diff'] ?? 0) == 0 && ($r['ledger']['input_diff'] ?? 0) == 0;
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('إقرار ضريبة القيمة المضافة') }}</h1>
            <p class="text-sm">{{ __('نفس خانات نموذج زاتكا، محسوبة من فواتيرك. انقل الأرقام لبوابة زاتكا ثم سجل الإقرار هنا كمقدم.') }}</p>
        </div>
        <a href="{{ route('facility.accounting.vat.export', $current) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-csv me-1"></i>{{ __('تصدير CSV') }}</a>
    </div>

    {{-- Period picker --}}
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <div class="flex flex-wrap gap-2 mb-4" data-no-unify>
            @foreach($presets as $p)
                @php $on = $p['from'] === $r['from'] && $p['to'] === $r['to']; @endphp
                <a href="{{ route('facility.accounting.vat', ['from' => $p['from'], 'to' => $p['to']]) }}" class="px-3 py-1.5 rounded-full text-xs font-semibold {{ $on ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $on ? 'color:var(--brand-bg) !important' : '' }}">{{ $p['label'] }}</a>
            @endforeach
        </div>
        <form method="GET" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            <div><label>{{ __('من') }}</label><input type="date" name="from" value="{{ $r['from'] }}" class="w-full"></div>
            <div><label>{{ __('إلى') }}</label><input type="date" name="to" value="{{ $r['to'] }}" class="w-full"></div>
            <div><button class="btn btn-outline-secondary w-full">{{ __('عرض الفترة') }}</button></div>
        </form>
    </div>

    {{-- Headline --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6">
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('ضريبة المبيعات (المخرجات)') }}</p><p class="text-xl font-bold">{{ $fmt($b[6]['vat']) }}</p><p class="text-[11px] tone-muted">{{ $r['counts']['sales'] }} {{ __('فاتورة مبيعات') }}</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('ضريبة المشتريات (المدخلات)') }}</p><p class="text-xl font-bold">{{ $fmt($b[12]['vat']) }}</p><p class="text-[11px] tone-muted">{{ $r['counts']['purchases'] }} {{ __('فاتورة مشتريات') }}</p></div>
        <div class="p-4 rounded-2xl tone-soft"><p class="text-xs tone-muted">{{ $r['net_due'] >= 0 ? __('صافي الضريبة المستحقة للسداد') : __('رصيد دائن لك (يرحل أو يسترد)') }}</p><p class="text-2xl font-black">{{ $fmt(abs($r['net_due'])) }} <span class="text-sm">{{ __('ر.س') }}</span></p>
            @if($r['filed'])<p class="text-[11px] mt-1"><i class="fas fa-circle-check ml-1"></i>{{ __('مقدم في') }} {{ $r['filed']->filed_at?->format('Y-m-d') }}@if($r['filed']->zatca_reference) · {{ $r['filed']->zatca_reference }}@endif</p>@endif
        </div>
    </div>

    @if(!$ledgerOk && ($r['ledger']['output'] !== null || $r['ledger']['input'] !== null))
        <div class="rounded-lg tone-alert px-4 py-3 text-sm mb-6">
            <i class="fas fa-triangle-exclamation ml-1"></i>{{ __('أرقام الفواتير لا تطابق حسابات الضريبة في الدفاتر لهذه الفترة') }}:
            {{ __('المخرجات') }} {{ $fmt($r['ledger']['output']) }} ({{ __('فرق') }} {{ $fmt($r['ledger']['output_diff']) }}) ·
            {{ __('المدخلات') }} {{ $fmt($r['ledger']['input']) }} ({{ __('فرق') }} {{ $fmt($r['ledger']['input_diff']) }}).
            {{ __('راجع القيود اليدوية أو الفواتير المؤرخة خارج الفترة قبل التقديم.') }}
        </div>
    @endif

    {{-- ZATCA form --}}
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr><th style="width:3rem">#</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ (ر.س)') }}</th><th>{{ __('التعديل (ر.س)') }}</th><th>{{ __('ضريبة القيمة المضافة (ر.س)') }}</th></tr></thead>
            <tbody>
                @foreach($b as $n => $box)
                    <tr class="{{ $isTotal($n) ? 'font-bold tone-faint' : '' }}">
                        <td>{{ $n }}</td>
                        <td>{{ $labels[$n] ?? '' }}</td>
                        <td>{{ $fmt($box['amount']) }}</td>
                        <td>{{ $fmt($box['adjustment']) }}</td>
                        <td>{{ $fmt($box['vat']) }}</td>
                    </tr>
                @endforeach
                <tr class="font-bold"><td>13</td><td>{{ __('إجمالي ضريبة القيمة المضافة المستحقة للفترة الحالية') }}</td><td></td><td></td><td>{{ $fmt($r['box13']) }}</td></tr>
                <tr><td>14</td><td>{{ __('تصحيحات من الفترات السابقة') }}</td><td></td><td></td><td>{{ $fmt($r['box14']) }}</td></tr>
                <tr><td>15</td><td>{{ __('ضريبة القيمة المضافة المرحلة من الفترة السابقة') }}</td><td></td><td></td><td>{{ $fmt($r['box15']) }}</td></tr>
                <tr class="font-black tone-soft"><td></td><td>{{ __('صافي الضريبة المستحقة (أو المستردة)') }}</td><td></td><td></td><td>{{ $fmt($r['net_due']) }}</td></tr>
            </tbody>
        </table>
    </div>
    @if(!empty($r['apportionment']))
        @php $ap = $r['apportionment']; @endphp
        <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
            <h3 class="font-bold mb-2">{{ __('تخصيص ضريبة المدخلات (توريدات معفاة في الفترة)') }}</h3>
            <div class="grid grid-cols-2 md:grid-cols-6 gap-3 text-sm">
                <div><div class="tone-muted">{{ __('توريدات خاضعة') }}</div><div class="font-bold">{{ $fmt($ap['taxable_supplies']) }}</div></div>
                <div><div class="tone-muted">{{ __('توريدات معفاة') }}</div><div class="font-bold">{{ $fmt($ap['exempt_supplies']) }}</div></div>
                <div><div class="tone-muted">{{ __('نسبة الاسترداد') }}</div><div class="font-bold">{{ $ap['ratio'] }}%</div></div>
                <div><div class="tone-muted">{{ __('ضريبة المدخلات') }}</div><div class="font-bold">{{ $fmt($ap['input_vat']) }}</div></div>
                <div><div class="tone-muted">{{ __('القابلة للاسترداد') }}</div><div class="font-bold">{{ $fmt($ap['recoverable']) }}</div></div>
                <div><div class="tone-muted">{{ __('غير قابلة للاسترداد (تكلفة)') }}</div><div class="font-bold">{{ $fmt($ap['non_recoverable']) }}</div></div>
            </div>
            <p class="text-xs tone-muted mt-2">{{ __('صافي الضريبة محسوب بالجزء القابل للاسترداد فقط. تسوى النسبة سنويا حسب اللائحة التنفيذية.') }}</p>
        </div>
    @endif
    <p class="text-xs tone-muted mb-6"><i class="fas fa-circle-info ml-1"></i>{{ __('تصنيف كل فاتورة (أساسي، صفري، معفى، خارج النطاق) يحدد خانتها في الإقرار. الإيجار السكني معفى (خانة 5)، والتصدير بنسبة صفر (خانة 3)، وبيع العقار خارج ضريبة القيمة المضافة.') }}</p>

    @unless($r['filed'])
        <form method="POST" action="{{ route('facility.accounting.vat.file') }}" class="bg-white rounded-lg shadow-sm p-5 mb-6 grid grid-cols-1 md:grid-cols-3 gap-3 items-end" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تسجيل الإقرار كمقدم؟ بتنحفظ الأرقام الحالية كما هي.')) }})">
            @csrf
            <input type="hidden" name="from" value="{{ $r['from'] }}"><input type="hidden" name="to" value="{{ $r['to'] }}">
            <div class="md:col-span-2"><label>{{ __('رقم مرجع الإقرار في زاتكا (اختياري)') }}</label><input name="zatca_reference" class="w-full" dir="ltr"></div>
            <div><button class="btn btn-primary w-full"><i class="fas fa-stamp me-1"></i>{{ __('تسجيل كمقدم') }}</button></div>
        </form>
    @endunless

    @if($filed->isNotEmpty())
        <h2 class="text-sm font-semibold mb-3"><i class="fas fa-clock-rotate-left ml-1 tone-text"></i>{{ __('الإقرارات المقدمة') }}</h2>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الفترة') }}</th><th>{{ __('صافي الضريبة') }}</th><th>{{ __('تاريخ التقديم') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
                <tbody>
                    @foreach($filed as $f)
                        <tr>
                            <td>{{ $f->period_from->format('Y-m-d') }} ← {{ $f->period_to->format('Y-m-d') }}</td>
                            <td class="font-bold">{{ $fmt($f->net_vat) }}</td>
                            <td>{{ $f->filed_at?->format('Y-m-d') }}</td>
                            <td dir="ltr">{{ $f->zatca_reference ?: '—' }}</td>
                            <td><a href="{{ route('facility.accounting.vat', ['from' => $f->period_from->toDateString(), 'to' => $f->period_to->toDateString()]) }}" title="{{ __('عرض') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

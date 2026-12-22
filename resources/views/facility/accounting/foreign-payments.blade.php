@extends('facility.layouts.app')

@section('title', __('ضريبة الاستقطاع والاستيراد'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $labels = collect($types)->map(fn ($t) => __($t['ar']));
    $vatLabels = ['none' => __('لا ضريبة قيمة مضافة'), 'reverse_charge' => __('خدمة مستوردة — احتساب عكسي (خانة 9)'), 'import_customs' => __('سلع مستوردة — ضريبة مدفوعة للجمارك (خانة 8)')];
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('المدفوعات لغير المقيمين والاستيراد') }}</h1>
            <p class="text-sm">{{ __('ضريبة الاستقطاع على المدفوعات لجهات غير مقيمة، والاحتساب العكسي على الخدمات المستوردة، وضريبة الاستيراد المدفوعة للجمارك.') }}</p>
        </div>
        <form method="GET" class="flex gap-2 items-end">
            <div><label class="text-sm">{{ __('الشهر') }}</label><input type="month" name="month" value="{{ $month }}" class="border rounded px-2 py-1"></div>
            <button class="btn btn-outline-secondary btn-sm">{{ __('عرض') }}</button>
        </form>
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded bg-red-50 text-red-800">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('إقرار ضريبة الاستقطاع لشهر') }} {{ $month }} <span class="text-sm font-normal tone-muted">— {{ __('يستحق في') }} {{ $return['due_date'] }}</span></h2>
        <table class="w-full text-sm mb-3">
            <thead><tr><th class="text-start">{{ __('نوع الدفعة') }}</th><th>{{ __('النسبة') }}</th><th>{{ __('العدد') }}</th><th>{{ __('المبلغ الإجمالي') }}</th><th>{{ __('الضريبة') }}</th></tr></thead>
            <tbody>
            @forelse($return['by_type'] as $t)
                <tr><td>{{ $t['label'] }}</td><td class="text-center">{{ $t['rate'] * 100 }}%</td><td class="text-center">{{ $t['count'] }}</td><td class="text-center">{{ $fmt($t['gross']) }}</td><td class="text-center">{{ $fmt($t['wht']) }}</td></tr>
            @empty
                <tr><td colspan="5" class="tone-muted">{{ __('لا توجد مدفوعات خاضعة للاستقطاع في هذا الشهر') }}</td></tr>
            @endforelse
            <tr class="font-bold border-t"><td>{{ __('الإجمالي') }}</td><td></td><td></td><td class="text-center">{{ $fmt($return['total_gross']) }}</td><td class="text-center">{{ $fmt($return['total_wht']) }}</td></tr>
            </tbody>
        </table>
        <div class="flex flex-wrap gap-3 items-end">
            <a href="{{ route('facility.accounting.foreign-payments.export', ['month' => $month]) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-csv me-1"></i>{{ __('تصدير CSV') }}</a>
            @if($return['unsettled'] > 0)
                <form method="POST" action="{{ route('facility.accounting.foreign-payments.settle') }}" class="flex gap-2 items-end">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <div><label class="text-xs">{{ __('السداد من') }}</label><select name="paid_from_account_id" class="border rounded px-2 py-1">@foreach($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->account_code }} — {{ $a->account_name_ar }}</option>@endforeach</select></div>
                    <div><label class="text-xs">{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ now()->toDateString() }}" class="border rounded px-2 py-1"></div>
                    <button class="btn btn-primary btn-sm">{{ __('ترحيل سداد') }} {{ $fmt($return['unsettled']) }}</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('facility.accounting.foreign-payments.store') }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
        @csrf
        <h2 class="font-bold mb-3">{{ __('تسجيل دفعة لغير مقيم أو استيراد') }}</h2>
        <div class="grid md:grid-cols-3 gap-4">
            <div><label class="text-sm">{{ __('التاريخ') }}</label><input type="date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" class="w-full border rounded px-2 py-1" required></div>
            <div><label class="text-sm">{{ __('المستفيد') }}</label><input type="text" name="payee_name" value="{{ old('payee_name') }}" class="w-full border rounded px-2 py-1" required></div>
            <div><label class="text-sm">{{ __('رمز الدولة (مثل AE، EG)') }}</label><input type="text" name="payee_country" maxlength="2" value="{{ old('payee_country') }}" class="w-full border rounded px-2 py-1" dir="ltr"></div>
            <div>
                <label class="text-sm">{{ __('نوع الدفعة') }}</label>
                <select name="payment_type" class="w-full border rounded px-2 py-1">
                    @foreach($labels as $k => $l)<option value="{{ $k }}" @selected(old('payment_type') === $k)>{{ $l }} ({{ $rates[$k] * 100 }}%)</option>@endforeach
                </select>
            </div>
            <div><label class="text-sm">{{ __('المبلغ الإجمالي قبل الاستقطاع') }}</label><input type="number" step="0.01" min="0.01" name="gross_amount" value="{{ old('gross_amount') }}" class="w-full border rounded px-2 py-1" required></div>
            <div><label class="text-sm">{{ __('المرجع') }}</label><input type="text" name="reference" value="{{ old('reference') }}" class="w-full border rounded px-2 py-1"></div>
            <div>
                <label class="text-sm">{{ __('حساب المصروف أو الأصل') }}</label>
                <select name="expense_account_id" class="w-full border rounded px-2 py-1">@foreach($expenseAccounts as $a)<option value="{{ $a->id }}">{{ $a->account_code }} — {{ $a->account_name_ar }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-sm">{{ __('الدفع من') }}</label>
                <select name="paid_from_account_id" class="w-full border rounded px-2 py-1">@foreach($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->account_code }} — {{ $a->account_name_ar }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-sm">{{ __('مركز التكلفة') }}</label>
                <select name="cost_center_id" class="w-full border rounded px-2 py-1"><option value="">—</option>@foreach($costCenters as $c)<option value="{{ $c->id }}">{{ $c->code }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-sm">{{ __('ضريبة القيمة المضافة') }}</label>
                <select name="vat_treatment" class="w-full border rounded px-2 py-1">@foreach($vatLabels as $k => $l)<option value="{{ $k }}" @selected(old('vat_treatment') === $k)>{{ $l }}</option>@endforeach</select>
            </div>
            <div><label class="text-sm">{{ __('وعاء الضريبة (القيمة الجمركية) — اتركه فارغا لاعتماد المبلغ') }}</label><input type="number" step="0.01" min="0" name="vat_base" value="{{ old('vat_base') }}" class="w-full border rounded px-2 py-1"></div>
            <div class="md:col-span-3"><label class="text-sm">{{ __('ملاحظات') }}</label><input type="text" name="notes" value="{{ old('notes') }}" class="w-full border rounded px-2 py-1"></div>
        </div>
        <button class="btn btn-primary mt-4">{{ __('تسجيل وترحيل') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المستفيد') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('الاستقطاع') }}</th><th>{{ __('المدفوع') }}</th><th>{{ __('ض.ق.م') }}</th><th>{{ __('القيد') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($payments as $p)
                <tr class="{{ $p->status === 'reversed' ? 'line-through tone-muted' : '' }}">
                    <td>{{ $p->payment_date->toDateString() }}</td><td>{{ $p->payee_name }} {{ $p->payee_country }}</td><td>{{ $labels[$p->payment_type] ?? $p->payment_type }}</td>
                    <td>{{ $fmt($p->gross_amount) }}</td><td>{{ $fmt($p->wht_amount) }}</td><td>{{ $fmt($p->net_paid) }}</td>
                    <td>{{ (float) $p->vat_amount > 0 ? $fmt($p->vat_amount) . ' — ' . ($p->vat_treatment === 'reverse_charge' ? __('عكسي') : __('جمارك')) : '—' }}</td>
                    <td>@if($p->journal)<a href="{{ route('facility.accounting.journals.show', $p->journal) }}">{{ $p->journal->number }}</a>@endif</td>
                    <td>@if($p->status === 'posted' && !$p->wht_settlement_journal_id)<form method="POST" action="{{ route('facility.accounting.foreign-payments.reverse', $p) }}" onsubmit="return confirm('{{ __('عكس الدفعة وقيدها؟') }}')">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('عكس') }}</button></form>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('facility.accounting.foreign-payments.rates') }}" class="bg-white rounded-lg shadow-sm p-5">
        @csrf
        <h2 class="font-bold mb-3">{{ __('نسب ضريبة الاستقطاع لهذه الشركة') }}</h2>
        <p class="text-xs tone-muted mb-3">{{ __('النسب الافتراضية حسب المادة 68 من نظام ضريبة الدخل. عدل النسبة عند وجود اتفاقية لتجنب الازدواج الضريبي مع دولة المستفيد.') }}</p>
        <div class="grid md:grid-cols-3 gap-3">
            @foreach($labels as $k => $l)
                <div><label class="text-sm">{{ $l }}</label><input type="number" step="0.01" min="0" max="100" name="rates[{{ $k }}]" value="{{ $rates[$k] * 100 }}" class="w-full border rounded px-2 py-1"></div>
            @endforeach
        </div>
        <button class="btn btn-outline-secondary mt-3">{{ __('حفظ النسب') }}</button>
    </form>
</div>
@endsection

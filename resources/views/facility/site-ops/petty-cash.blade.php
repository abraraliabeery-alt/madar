@extends('facility.layouts.app')

@section('title', __('العهد النقدية'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $me = auth()->user();
    $canApprove = \App\Support\FacilityAccess::can($me, 'pettycash.approve');
    $canSpend = \App\Support\FacilityAccess::can($me, 'pettycash.edit');
    $types = \App\Models\ProjectCostEntry::typeLabels();
    $txTypes = \App\Support\SiteLabels::map(\App\Support\SiteLabels::TX_TYPES);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('العهد النقدية') }}</h1>
        <p class="text-sm">{{ __('عهدة لكل مهندس أو موقع: التعزيز من الصندوق أو البنك، المصروفات تعتمد ثم تنزل على المشروع وبنده (أو مصروفات عمومية)، والمتبقي يرجع.') }}</p>
    </div>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if($pending->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm p-4 mb-6" style="border:1px solid var(--brand-brown)">
        <h3 class="font-semibold mb-3 tone-text"><i class="fas fa-hourglass-half me-1"></i>{{ __('مصروفات بانتظار الاعتماد') }} ({{ $pending->count() }})</h3>
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العهدة') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الضريبة') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($pending as $t)
                <tr><td>{{ $t->transaction_date->format('Y-m-d') }}</td><td>{{ $t->fund?->tr('name') }}</td><td>{{ $t->project?->title ?? __('مصروفات عمومية') }}<span class="text-[11px] tone-muted"> · {{ $types[$t->cost_type] ?? '' }}</span></td>
                    <td>{{ $t->tr('description') }} <span class="text-[11px] tone-muted">{{ $t->supplier_name }} {{ $t->receipt_number }}</span></td><td>{{ $fmt($t->amount) }}</td><td>{{ $fmt($t->vat_amount) }}</td>
                    <td class="whitespace-nowrap">@if($canApprove)
                        <form method="POST" action="{{ route('facility.petty-cash.decide', $t) }}" class="inline">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-sm btn-primary" title="{{ __('اعتماد') }}"><i class="fas fa-check"></i></button></form>
                        <form method="POST" action="{{ route('facility.petty-cash.decide', $t) }}" class="inline">@csrf<input type="hidden" name="decision" value="reject"><button class="btn btn-sm btn-outline-danger" title="{{ __('رفض') }}"><i class="fas fa-xmark"></i></button></form>
                    @endif</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
        @foreach($funds as ['fund' => $f, 'balance' => $b])
            <div class="bg-white rounded-lg shadow-sm p-4">
                <div class="flex justify-between items-start mb-2">
                    <div><p class="font-bold">{{ $f->tr('name') }}</p><p class="text-xs tone-muted">{{ $f->custodian?->name }} @if($f->project)· {{ $f->project->title }}@endif</p></div>
                    <div class="text-end"><p class="text-xs tone-muted">{{ __('الرصيد') }}</p><p class="text-xl font-bold">{{ $fmt($b['balance']) }}</p>
                        @if((float) $f->limit_amount > 0)<p class="text-[11px] tone-muted">{{ __('السقف') }} {{ $fmt($f->limit_amount) }}</p>@endif</div>
                </div>
                @if($b['pending'] > 0)<p class="text-xs tone-text mb-2">{{ __('بانتظار الاعتماد') }} {{ $fmt($b['pending']) }}</p>@endif
                @if($canApprove)
                <details class="mb-1"><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('تعزيز') }}</summary>
                    <form method="POST" action="{{ route('facility.petty-cash.top-up', $f) }}" class="grid grid-cols-2 gap-1 mt-1">@csrf
                        <input type="number" step="0.01" min="0.01" name="amount" placeholder="{{ __('المبلغ') }}" required>
                        <select name="paid_from"><option value="1100">{{ __('الصندوق (1100)') }}</option><option value="1200">{{ __('البنك (1200)') }}</option></select>
                        <input type="date" name="transaction_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <button class="btn btn-sm btn-primary">{{ __('تعزيز') }}</button>
                    </form></details>
                <details class="mb-1"><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('استلام المتبقي (إرجاع)') }}</summary>
                    <form method="POST" action="{{ route('facility.petty-cash.return', $f) }}" class="grid grid-cols-2 gap-1 mt-1">@csrf
                        <input type="number" step="0.01" min="0.01" name="amount" value="{{ $b['available'] > 0 ? $b['available'] : '' }}" required>
                        <select name="paid_from"><option value="1100">{{ __('الصندوق (1100)') }}</option><option value="1200">{{ __('البنك (1200)') }}</option></select>
                        <input type="date" name="transaction_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <button class="btn btn-sm btn-outline-primary">{{ __('استلام') }}</button>
                    </form></details>
                @endif
                @if($canSpend)
                <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('مصروف') }}</summary>
                    <form method="POST" action="{{ route('facility.petty-cash.expense', $f) }}" class="grid grid-cols-2 gap-1 mt-1">@csrf
                        <input type="date" name="transaction_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                        <select name="product_id"><option value="">{{ __('مصروفات عمومية') }}</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($f->product_id == $p->id)>{{ $p->title }}</option>@endforeach</select>
                        <select name="cost_type">@foreach($types as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <input type="number" step="0.01" min="0.01" name="amount" placeholder="{{ __('قبل الضريبة') }}" required>
                        <input type="number" step="0.01" min="0" name="vat_amount" placeholder="{{ __('الضريبة') }}">
                        <input name="supplier_name" placeholder="{{ __('المورد') }}">
                        <div class="col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('البيان'), 'requiredFirst' => true]]])</div>
                        <button class="btn btn-sm btn-outline-primary">{{ __('تسجيل') }}</button>
                    </form></details>
                @endif
            </div>
        @endforeach
        @if($canApprove)
        <div class="bg-white rounded-lg shadow-sm p-4">
            <p class="font-bold mb-2">{{ __('فتح عهدة جديدة') }}</p>
            <form method="POST" action="{{ route('facility.petty-cash.store') }}" class="grid gap-2">@csrf
                @include('components.translations-repeater', [
                    'id' => 'tr_fund_new',
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم العهدة'), 'requiredFirst' => true]],
                    'items' => [],
                    'maxItems' => count(config('locales.available', [])) ?: null,
                ])
                <select name="custodian_user_id" required><option value="">{{ __('أمين العهدة') }}</option>@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                <select name="product_id"><option value="">{{ __('بدون مشروع محدد') }}</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach</select>
                <input type="number" step="0.01" min="0" name="limit_amount" placeholder="{{ __('السقف (اختياري)') }}">
                <button class="btn btn-primary">{{ __('فتح') }}</button>
            </form>
        </div>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العهدة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse($recent as $t)
                <tr><td>{{ $t->transaction_date->format('Y-m-d') }}</td><td>{{ $t->fund?->tr('name') }}</td><td>{{ $txTypes[$t->type] ?? $t->type }}</td><td class="text-xs">{{ $t->type === 'expense' ? ($t->project?->title ?? __('مصروفات عمومية')) : '—' }}</td>
                    <td>{{ $t->tr('description') }}</td><td>{{ $fmt((float) $t->amount + (float) $t->vat_amount) }}</td><td class="text-xs">{{ \App\Support\SiteLabels::status($t->status) }}</td></tr>
            @empty
                <tr><td colspan="7" class="text-center tone-muted py-6">{{ __('لا توجد حركات') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

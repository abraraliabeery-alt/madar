@extends('facility.layouts.app')

@section('title', __('سجل الأصول الثابتة'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $methods = \App\Models\FixedAsset::methodLabels();
    $statuses = \App\Models\FixedAsset::statusLabels();
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('سجل الأصول الثابتة') }}</h1>
            <p class="text-sm">{{ __('التكلفة والإهلاك المتراكم والقيمة الدفترية لكل أصل (معيار المحاسبة الدولي 16). الإهلاك الشهري يرحل على مركز تكلفة الأصل.') }}</p>
        </div>
        <form method="POST" action="{{ route('facility.accounting.fixed-assets.depreciate') }}" class="flex gap-2 items-end">
            @csrf
            <div><label class="text-xs">{{ __('ترحيل الإهلاك حتى شهر') }}</label><input type="month" name="period" value="{{ now()->subMonthNoOverflow()->format('Y-m') }}" required></div>
            <button class="btn btn-primary btn-sm"><i class="fas fa-calculator me-1"></i>{{ __('تشغيل الإهلاك') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('إجمالي التكلفة') }}</div><div class="text-xl font-bold">{{ $fmt($report['totals']['cost']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('مجمع الإهلاك') }}</div><div class="text-xl font-bold">{{ $fmt($report['totals']['accumulated']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('صافي القيمة الدفترية') }}</div><div class="text-xl font-bold">{{ $fmt($report['totals']['book_value']) }}</div></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('تسجيل أصل جديد') }}</h2>
        <form method="POST" action="{{ route('facility.accounting.fixed-assets.store') }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div class="col-span-2 md:col-span-4">
                @include('components.translations-repeater', [
                    'id' => 'tr_asset_new',
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم الأصل'), 'requiredFirst' => true]],
                    'items' => [],
                    'maxItems' => count(config('locales.available', [])) ?: null,
                ])
            </div>
            <div><label>{{ __('الفئة') }}</label><select name="asset_category_id" required class="w-full">@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->tr('name') }} ({{ $c->useful_life_months ? round($c->useful_life_months / 12, 1) . ' ' . __('سنة') : __('لا يهلك') }})</option>@endforeach</select></div>
            <div><label>{{ __('تاريخ الشراء') }}</label><input type="date" name="acquisition_date" value="{{ old('acquisition_date', now()->toDateString()) }}" required class="w-full"></div>
            <div><label>{{ __('التكلفة (بدون الضريبة)') }}</label><input type="number" step="0.01" min="0.01" name="cost" value="{{ old('cost') }}" required class="w-full"></div>
            <div><label>{{ __('القيمة المتبقية') }}</label><input type="number" step="0.01" min="0" name="residual_value" value="{{ old('residual_value') }}" class="w-full"></div>
            <div><label>{{ __('العمر بالأشهر (اختياري)') }}</label><input type="number" min="0" name="useful_life_months" value="{{ old('useful_life_months') }}" class="w-full"></div>
            <div><label>{{ __('طريقة الإهلاك') }}</label><select name="method" class="w-full"><option value="">{{ __('حسب الفئة') }}</option>@foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label>{{ __('مركز التكلفة') }}</label><select name="cost_center_id" class="w-full"><option value="">—</option>@foreach($costCenters as $cc)<option value="{{ $cc->id }}">{{ $cc->label }}</option>@endforeach</select></div>
            <div><label>{{ __('ربط بمعدة') }}</label><select name="equipment_id" class="w-full"><option value="">—</option>@foreach($equipment as $e)<option value="{{ $e->id }}">{{ $e->code }} — {{ $e->tr('name') }}</option>@endforeach</select></div>
            <div><label>{{ __('طريقة السداد') }}</label><select name="funding_account" class="w-full"><option value="2100">{{ __('آجل — ذمم موردين') }}</option><option value="1200">{{ __('من البنك') }}</option><option value="1100">{{ __('نقدا') }}</option><option value="none">{{ __('مسجل سابقا (بدون قيد)') }}</option></select></div>
            <div><label>{{ __('إهلاك سابق (لأصل منقول)') }}</label><input type="number" step="0.01" min="0" name="opening_accumulated" value="{{ old('opening_accumulated') }}" class="w-full"></div>
            <div><label>{{ __('الرقم التسلسلي') }}</label><input name="serial_number" value="{{ old('serial_number') }}" class="w-full"></div>
            <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('تسجيل') }}</button></div>
        <div class="col-span-2 md:col-span-4"><x-custom-fields entity="fixed_asset" /></div></form>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الأصل') }}</th><th>{{ __('الفئة') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('مجمع الإهلاك') }}</th><th>{{ __('القيمة الدفترية') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse($report['rows'] as $r)
                <tr class="{{ $r->disposed ? 'opacity-60' : '' }}">
                    <td class="whitespace-nowrap font-semibold"><a href="{{ route('facility.accounting.fixed-assets.show', $r->asset) }}">{{ $r->asset->asset_number }}</a></td>
                    <td>{{ $r->asset->tr('name') }}@if($r->asset->equipment) <span class="text-xs tone-muted">({{ $r->asset->equipment->code }})</span>@endif</td>
                    <td class="text-xs">{{ $r->asset->category?->tr('name') }}</td>
                    <td class="text-xs">{{ $methods[$r->asset->method] ?? $r->asset->method }}</td>
                    <td>{{ $fmt($r->cost) }}</td><td>{{ $fmt($r->accumulated) }}</td><td class="font-bold">{{ $fmt($r->book_value) }}</td>
                    <td class="text-xs">{{ $statuses[$r->asset->status] ?? $r->asset->status }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center tone-muted py-6">{{ __('لا توجد أصول مسجلة بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <h2 class="font-bold mb-3">{{ __('فئات الأصول') }}</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الفئة') }}</th><th>{{ __('حساب التكلفة') }}</th><th>{{ __('العمر بالأشهر') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('نسبة القيمة المتبقية') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($categories as $c)
                <tr>
                    <form method="POST" action="{{ route('facility.accounting.fixed-assets.categories.update', $c) }}">
                        @csrf @method('PUT')
                        <td>{{ $c->tr('name') }}</td><td>{{ $c->cost_account }}</td>
                        <td><input type="number" min="0" name="useful_life_months" value="{{ $c->useful_life_months }}" style="width:90px"></td>
                        <td><select name="method">@foreach($methods as $k => $l)<option value="{{ $k }}" @selected($c->method === $k)>{{ $l }}</option>@endforeach</select></td>
                        <td><input type="number" step="0.01" min="0" max="100" name="residual_percent" value="{{ (float) $c->residual_percent }}" style="width:80px"></td>
                        <td><button class="btn btn-outline-secondary btn-sm">{{ __('حفظ') }}</button></td>
                    </form>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>
@endsection

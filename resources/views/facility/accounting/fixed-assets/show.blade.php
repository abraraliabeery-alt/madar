@extends('facility.layouts.app')

@section('title', $asset->asset_number)

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $statuses = \App\Models\FixedAsset::statusLabels();
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $asset->asset_number }} — {{ $asset->tr('name') }}</h1>
            <p class="text-sm">{{ $asset->category?->tr('name') }} · {{ \App\Models\FixedAsset::methodLabels()[$asset->method] ?? '' }} · {{ $statuses[$asset->status] ?? $asset->status }}</p>
        </div>
        <a href="{{ route('facility.accounting.fixed-assets.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('السجل') }}</a>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        @foreach([[__('تاريخ الشراء'), $asset->acquisition_date?->format('Y-m-d')], [__('التكلفة'), $fmt($asset->cost)], [__('مجمع الإهلاك'), $fmt($asset->accumulated_depreciation)], [__('القيمة الدفترية'), $fmt($asset->book_value)], [__('العمر الإنتاجي'), $asset->useful_life_months . ' ' . __('شهر')]] as [$l, $v])
            <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ $l }}</div><div class="font-bold">{{ $v }}</div></div>
        @endforeach
    </div>

    @if($asset->status !== 'disposed')
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('استبعاد / بيع الأصل') }}</h2>
        <form method="POST" action="{{ route('facility.accounting.fixed-assets.dispose', $asset) }}" class="grid grid-cols-2 md:grid-cols-5 gap-3 items-end" onsubmit="return confirm('{{ __('استبعاد الأصل نهائيا؟') }}')">
            @csrf
            <div><label>{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ now()->toDateString() }}" required class="w-full"></div>
            <div><label>{{ __('قيمة البيع (صفر للإتلاف)') }}</label><input type="number" step="0.01" min="0" name="proceeds" value="0" required class="w-full"></div>
            <div><label>{{ __('المتحصلات إلى') }}</label><select name="proceeds_account" class="w-full"><option value="1200">{{ __('البنك') }}</option><option value="1100">{{ __('الصندوق') }}</option><option value="1300">{{ __('ذمم مدينة') }}</option></select></div>
            <div><label class="inline-flex items-center gap-2"><input type="checkbox" name="vat" value="1"> {{ __('خاضع لضريبة القيمة المضافة') }}</label></div>
            <div><button class="btn btn-primary w-full">{{ __('استبعاد') }}</button></div>
        </form>
    </div>
    @else
        <div class="alert alert-info mb-6">{{ __('مستبعد بتاريخ') }} {{ $asset->disposed_at?->format('Y-m-d') }} — {{ __('المتحصلات') }} {{ $fmt($asset->disposal_proceeds) }} — {{ (float) $asset->disposal_gain_loss >= 0 ? __('ربح') : __('خسارة') }} {{ $fmt(abs((float) $asset->disposal_gain_loss)) }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الشهر') }}</th><th>{{ __('الإهلاك') }}</th><th>{{ __('القيمة الدفترية بعده') }}</th><th>{{ __('القيد') }}</th></tr></thead>
            <tbody>
            @forelse($asset->depreciations->sortBy('period') as $d)
                <tr><td>{{ $d->period }}</td><td>{{ $fmt($d->amount) }}</td><td>{{ $fmt($d->book_value_after) }}</td><td>@if($d->journal_entry_id)<a href="{{ route('facility.accounting.journals.show', $d->journal_entry_id) }}">#{{ $d->journal_entry_id }}</a>@endif</td></tr>
            @empty
                <tr><td colspan="4" class="text-center tone-muted py-4">{{ __('لم يرحل إهلاك بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-custom-fields-view :model="$asset" />
</div>
@endsection

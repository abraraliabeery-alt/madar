@extends('facility.layouts.app')

@section('title', __('التقارير الموحدة للشركات'))

<?php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $sectionLabels = [
        'revenue' => __('الإيرادات'), 'cost_of_sales' => __('تكلفة الإيرادات'), 'expenses' => __('المصروفات'),
        'assets' => __('الأصول'), 'liabilities' => __('الخصوم'), 'equity' => __('حقوق الملكية'),
    ];
    $chosenIds = $companies->pluck('id')->all();
?>

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('التقارير الموحدة للشركات') }}</h1>
        <p class="text-sm">{{ __('قائمة الدخل والمركز المالي لكل شركة تملكها جنب بعض مع الإجمالي. الحسابات تطابق بالرقم، فخل دليل الحسابات بنفس الأرقام في كل الشركات.') }}</p>
    </div>

    @if($available->isEmpty())
        <div class="rounded-lg tone-soft p-5 text-sm">{{ __('هذا التقرير لمالك الشركات فقط.') }}</div>
    @else
    <form method="GET" class="bg-white rounded-lg shadow-sm p-5 mb-6 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div><label>{{ __('من') }}</label><input type="date" name="from" value="{{ $from }}" class="w-full"></div>
        <div><label>{{ __('إلى') }}</label><input type="date" name="to" value="{{ $to }}" class="w-full"></div>
        <div class="col-span-2 flex flex-wrap gap-3">
            @foreach($available as $c)
                <label class="inline-flex items-center gap-1 text-sm"><input type="checkbox" name="companies[]" value="{{ $c->id }}" @checked(in_array($c->id, $chosenIds))> {{ $c->name }}</label>
            @endforeach
        </div>
        <div><button class="btn btn-outline-secondary w-full">{{ __('عرض') }}</button></div>
    </form>

    @if($report)
        @foreach(['pl' => __('قائمة الدخل الموحدة') . ' (' . $from . ' → ' . $to . ')', 'bs' => __('قائمة المركز المالي الموحدة كما في') . ' ' . $to] as $part => $title)
            <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
                <div class="p-4 pb-0 flex items-center justify-between">
                    <h2 class="text-sm font-semibold">{{ $title }}</h2>
                    @if($part === 'bs' && !$report['balanced'])<span class="text-xs tone-text"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('الأصول لا تساوي الخصوم وحقوق الملكية — راجع الأرصدة الافتتاحية') }}</span>@endif
                </div>
                <table class="w-full text-sm">
                    <thead><tr>
                        <th>{{ __('الحساب') }}</th>
                        @foreach($companies as $c)<th>{{ $c->name }}</th>@endforeach
                        <th>{{ __('الإجمالي') }}</th>
                        <th>{{ __('الاستبعادات البينية') }}</th>
                        <th>{{ __('الموحد') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($report[$part] as $section => $data)
                            <tr class="font-semibold tone-soft"><td colspan="{{ $companies->count() + 4 }}">{{ $sectionLabels[$section] }}</td></tr>
                            @foreach($data['rows'] as $row)
                                <tr>
                                    <td><span class="tone-muted text-xs">{{ $row['code'] }}</span> {{ $row['name'] }}</td>
                                    @foreach($companies as $c)<td>{{ $fmt($row['by'][$c->id] ?? 0) }}</td>@endforeach
                                    <td>{{ $fmt($row['total']) }}</td>
                                    <td class="tone-muted">{{ ($row['elimination'] ?? 0) != 0 ? $fmt($row['elimination']) : '' }}</td>
                                    <td class="font-semibold">{{ $fmt($row['consolidated'] ?? $row['total']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="font-semibold">
                                <td>{{ __('إجمالي') }} {{ $sectionLabels[$section] }}</td>
                                @foreach($companies as $c)<td>{{ $fmt($data['by'][$c->id] ?? 0) }}</td>@endforeach
                                <td>{{ $fmt($data['total']) }}</td>
                                <td>{{ $fmt($data['elimination'] ?? 0) }}</td>
                                <td>{{ $fmt($data['consolidated'] ?? $data['total']) }}</td>
                            </tr>
                        @endforeach
                        @if($part === 'pl')
                            <tr class="font-bold">
                                <td>{{ __('صافي الربح') }}</td>
                                @foreach($companies as $c)<td class="{{ $report['net'][$c->id] < 0 ? 'tone-text' : '' }}">{{ $fmt($report['net'][$c->id]) }}</td>@endforeach
                                <td>{{ $fmt($report['net_total']) }}</td>
                                <td></td>
                                <td class="{{ $report['net_consolidated'] < 0 ? 'tone-text' : '' }}">{{ $fmt($report['net_consolidated']) }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        @endforeach
        @if(abs($report['intercompany_difference']) >= 0.01 || abs($report['intercompany_pl_difference']) >= 0.01)
            <div class="rounded-lg tone-soft p-4 text-sm mb-4"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('أرصدة بينية غير متطابقة بين الشركات') }}: {{ __('المركز المالي') }} {{ $fmt($report['intercompany_difference']) }} — {{ __('قائمة الدخل') }} {{ $fmt($report['intercompany_pl_difference']) }}. {{ __('طابق المستحق من/إلى الشركات الشقيقة قبل اعتماد القوائم الموحدة.') }}</div>
        @endif
        <form method="POST" action="{{ route('facility.accounting.reports.consolidated.intercompany') }}" class="bg-white rounded-lg shadow-sm p-4 text-sm">
            @csrf
            @foreach($companies as $c)<input type="hidden" name="companies[]" value="{{ $c->id }}">@endforeach
            <label class="font-semibold">{{ __('حسابات المعاملات البينية (تستبعد في التوحيد)') }}</label>
            <input name="codes" value="{{ implode(', ', $report['intercompany_codes']) }}" class="w-full mt-1" placeholder="1350, 2230, 4920, 5920">
            <p class="text-xs tone-muted mt-1">{{ __('أرقام الحسابات مفصولة بفاصلة. «تجهيز الحسابات» يضيف المستحق من/إلى شركات المجموعة وإيراداتها وتكاليفها لكل شركة.') }}</p>
            <div class="flex gap-2 mt-2">
                <button class="btn btn-outline-secondary btn-sm">{{ __('حفظ') }}</button>
                <button name="setup" value="1" class="btn btn-outline-secondary btn-sm">{{ __('تجهيز الحسابات البينية') }}</button>
            </div>
        </form>
    @endif
    @endif
</div>
@endsection

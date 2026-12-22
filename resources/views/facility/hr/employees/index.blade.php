@extends('facility.layouts.app')

@section('title', __('الموظفون'))

@section('content')
@php
    $docLabels = ['id' => __('الإقامة/الهوية'), 'work_permit' => __('رخصة العمل'), 'passport' => __('الجواز')];
    $statusLabels = ['active' => __('على رأس العمل'), 'on_leave' => __('في إجازة'), 'terminated' => __('منتهي الخدمة')];
    $projectName = fn ($p) => $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id)) : null;
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('الموارد البشرية') }}</h1>
            <p class="text-sm">{{ __('ملفات العمالة والإقامات ورخص العمل وتوزيعهم على المشاريع') }}</p>
        </div>
        <a href="{{ route('facility.hr.employees.create') }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('موظف جديد') }}</a>
    </div>

    @include('facility.hr._nav')

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6">
        @foreach([
            ['label' => __('على رأس العمل'), 'value' => $stats['active'], 'icon' => 'fa-users', 'alert' => false, 'url' => route('facility.hr.employees.index')],
            ['label' => __('وثائق منتهية'), 'value' => $stats['expired'], 'icon' => 'fa-triangle-exclamation', 'alert' => $stats['expired'] > 0, 'url' => route('facility.hr.employees.index', ['expiring' => 1])],
            ['label' => __('تنتهي خلال 60 يوم'), 'value' => $stats['expiring'], 'icon' => 'fa-hourglass-half', 'alert' => $stats['expiring'] > 0, 'url' => route('facility.hr.employees.index', ['expiring' => 1])],
            ['label' => __('بدون مشروع'), 'value' => $stats['unassigned'], 'icon' => 'fa-person-circle-question', 'alert' => false, 'url' => null],
            ['label' => __('الرواتب الشهرية'), 'value' => number_format($stats['payroll']), 'icon' => 'fa-sack-dollar', 'alert' => false, 'url' => route('facility.hr.payroll.index')],
        ] as $k)
            <{{ $k['url'] ? 'a href=' . $k['url'] : 'div' }} class="flex items-center gap-3 p-4 rounded-2xl border {{ $k['alert'] ? 'border-teal-600' : '' }}" style="text-decoration:none;border-color:var(--brand-border)">
                <span class="w-10 h-10 rounded-xl inline-flex items-center justify-center {{ $k['alert'] ? 'tone-alert' : 'tone-soft' }}"><i class="fas {{ $k['icon'] }}"></i></span>
                <span>
                    <span class="block text-xs tone-muted">{{ $k['label'] }}</span>
                    <span class="block text-xl font-bold {{ $k['alert'] ? 'tone-text' : 'tone-fg' }}">{{ $k['value'] }}</span>
                </span>
            </{{ $k['url'] ? 'a' : 'div' }}>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('اسم، رقم إقامة أو رقم وظيفي') }}" class="md:col-span-2">
        <select name="product_id">
            <option value="">{{ __('كل المشاريع') }}</option>
            @foreach($projects as $p)
                <option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $projectName($p) }}</option>
            @endforeach
        </select>
        <select name="status">
            <option value="">{{ __('على رأس العمل وفي إجازة') }}</option>
            @foreach($statusLabels as $k => $l)
                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <x-custom-fields-filters :fields="$cfFields" />
        <div class="flex gap-2">
            <button class="btn btn-primary">{{ __('بحث') }}</button>
            <a href="{{ route('facility.hr.employees.index') }}" class="btn btn-outline-secondary">{{ __('تفريغ') }}</a>
        </div>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr>
                    <th>{{ __('الموظف') }}</th>
                    <th>{{ __('المشروع الحالي') }}</th>
                    <th>{{ __('الإقامة/الهوية') }}</th>
                    <th>{{ __('رخصة العمل') }}</th>
                    @php $seePay = \App\Support\FacilityAccess::can(auth()->user(), ['payroll.view', 'hr.edit']); @endphp
                    @if($seePay)<th>{{ __('الراتب الشهري') }}</th>@endif
                    @foreach($cfColumns as $col)<th>{{ $col->getTranslatedName() }}</th>@endforeach
                    <th>{{ __('الحالة') }}</th>
                    <th>{{ __('الإجراءات') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $e)
                    @php
                        $docs = collect($e->expiringDocuments())->keyBy('key');
                        $cell = function ($key, $date) use ($docs) {
                            if (!$date) return '<span class="tone-muted">—</span>';
                            $d = $docs->get($key);
                            if (!$d) return e($date->format('Y-m-d'));
                            $txt = $d['days'] < 0 ? __('منتهية منذ') . ' ' . abs($d['days']) . ' ' . __('يوم') : __('باقي') . ' ' . $d['days'] . ' ' . __('يوم');
                            return '<span class="tone-text font-bold"><i class="fas fa-triangle-exclamation ml-1"></i>' . e($date->format('Y-m-d')) . '</span><span class="block text-xs tone-text">' . e($txt) . '</span>';
                        };
                    @endphp
                    <tr class="{{ $docs->contains(fn ($d) => $d['days'] < 0) ? 'tone-alert-row' : '' }}">
                        <td>
                            <a href="{{ route('facility.hr.employees.show', $e) }}" class="font-semibold">{{ $e->name }}</a>
                            <span class="block text-xs tone-muted">{{ $e->job_title }}@if($e->employee_number) · {{ $e->employee_number }}@endif</span>
                        </td>
                        <td>{!! $e->project ? e($projectName($e->project)) : '<span class="tone-muted">' . e(__('بدون مشروع')) . '</span>' !!}</td>
                        <td>{!! $cell('id', $e->id_expiry) !!}</td>
                        <td>{!! $cell('work_permit', $e->work_permit_expiry) !!}</td>
                        @if($seePay)<td class="whitespace-nowrap">{{ number_format($e->monthly_total) }} {{ __('ر.س') }}</td>@endif
                        @foreach($cfColumns as $col)<td>{{ ($cfValues->get($e->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                        <td><span class="px-2 py-0.5 rounded-full text-xs {{ $e->status === 'active' ? 'tone-soft' : 'tone-outline' }}">{{ $statusLabels[$e->status] ?? $e->status }}</span></td>
                        <td>
                            <a href="{{ route('facility.hr.employees.show', $e) }}" title="{{ __('عرض') }}"><i class="fas fa-eye"></i></a>
                            <a href="{{ route('facility.hr.employees.edit', $e) }}" title="{{ __('تعديل') }}"><i class="fas fa-pen"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 7 + $cfColumns->count() }}" class="text-center tone-muted py-6">
                        {{ __('لا يوجد موظفون بعد.') }}
                        <a href="{{ route('facility.hr.employees.create') }}" class="tone-text font-semibold">{{ __('أضف أول موظف') }}</a>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $employees->links() }}</div>
</div>
@endsection

@extends('facility.layouts.app')

@php
    $pt = $project->translations->firstWhere('locale', app()->getLocale()) ?? $project->translations->first();
    $fmt = fn ($v, $d = 0) => number_format((float) $v, $d);
    $unitLabels = ['m3' => __('م³'), 'm2' => __('م²'), 'm' => __('م.ط'), 'ton' => __('طن'), 'kg' => __('كجم'), 'no' => __('عدد'), 'ls' => __('مقطوعية'), 'day' => __('يوم')];
    $clientCerts = $certificates->where('party', 'client');
    $certifiedToDate = $clientCerts->where('kind', 'progress')->sum('gross_this');
    $statusLabels = ['draft' => __('مسودة'), 'approved' => __('معتمد'), 'rejected' => __('مرفوض')];
    $me = auth()->user();
    $canView = \App\Support\FacilityAccess::can($me, 'contracting.commercial.view');
    $canEdit = \App\Support\FacilityAccess::can($me, 'contracting.commercial.manage');
    $canSchedule = \App\Support\FacilityAccess::can($me, 'contracting.schedule.manage');
    $tabs = [
        'boq' => ['fa-table-list', __('جدول الكميات')],
        'costs' => ['fa-scale-unbalanced', __('الميزانية والتكلفة')],
        'certificates' => ['fa-file-invoice-dollar', __('المستخلصات')],
        'variations' => ['fa-code-compare', __('أوامر التغيير')],
        'subcontracts' => ['fa-people-carry-box', __('مقاولو الباطن')],
        'claims' => ['fa-scale-balanced', __('المطالبات والتأخير والمحتجز')],
        'advance' => ['fa-shield-halved', __('الدفعة المقدمة والضمانات')],
        'schedule' => ['fa-bars-progress', __('الجدول الزمني')],
    ];
    if (!$canView) {
        $tabs = array_intersect_key($tabs, ['schedule' => 1]);
    }
@endphp

@section('title', __('التجاري والتنفيذ') . ' — ' . ($pt->title ?? ''))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <a href="{{ route('facility.projects.show', $project) }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ $pt->title ?? __('المشروع') }}</a>
            <h1 class="text-2xl font-bold">{{ __('التجاري والتنفيذ') }}</h1>
            <p class="text-sm">{{ __('جدول الكميات، المستخلصات والضمان، أوامر التغيير، مقاولو الباطن، والجدول الزمني') }}</p>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    {{-- Commercial summary (money figures only for roles that may see them) --}}
    @if($canView)
    @php $devHeader = \App\Services\ContractingService::developmentProject($project->id); @endphp
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6">
        @foreach([
            ['label' => $devHeader ? __('ميزانية التنفيذ بعد التغييرات') : __('قيمة العقد بعد التغييرات'), 'value' => $fmt($summary['revised']), 'sub' => __('الأصلي') . ' ' . $fmt($summary['original']) . ($summary['approved_variations'] ? ' · ' . __('تغييرات') . ' ' . ($summary['approved_variations'] > 0 ? '+' : '') . $fmt($summary['approved_variations']) : ''), 'alert' => false],
            ['label' => $devHeader ? __('المنفذ والمعتمد حتى الآن') : __('المنفذ والمستخلص حتى الآن'), 'value' => $fmt($certifiedToDate), 'sub' => $summary['revised'] > 0 ? round($certifiedToDate / $summary['revised'] * 100) . '% ' . ($devHeader ? __('من الميزانية') : __('من العقد')) : '', 'alert' => false],
            $devHeader
                ? ['label' => __('نسبة الإنجاز المعتمدة'), 'value' => (float) $devHeader->certified_percent . '%', 'sub' => __('مشروع التطوير') . ' ' . $devHeader->code, 'alert' => false]
                : ['label' => __('ضمان محتجز لدى العميل'), 'value' => $fmt($retention['client']), 'sub' => __('يفرج عنه بعد الاستلام'), 'alert' => false],
            ['label' => __('أوامر تغيير بانتظار الاعتماد'), 'value' => $variations->where('status', 'draft')->count(), 'sub' => $summary['pending_variations'] ? $fmt($summary['pending_variations']) . ' ' . __('ر.س') : '', 'alert' => $variations->where('status', 'draft')->count() > 0],
            ['label' => __('الإنجاز الفعلي'), 'value' => $schedule['actual'] !== null ? $schedule['actual'] . '%' : '—', 'sub' => $schedule['actual'] !== null ? __('المخطط حتى اليوم') . ' ' . $schedule['planned'] . '%' . ($schedule['late'] ? ' · ' . __('متأخر عن الخطة') : '') : __('أضف مراحل الجدول'), 'alert' => $schedule['late']],
        ] as $k)
            <div class="p-4 rounded-2xl border" style="border-color:{{ $k['alert'] ? 'var(--brand-brown)' : 'var(--brand-border)' }}">
                <p class="text-xs tone-muted">{{ $k['label'] }}</p>
                <p class="text-xl font-bold {{ $k['alert'] ? 'tone-text' : 'tone-fg' }}">@if($k['alert'])<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $k['value'] }}</p>
                <p class="text-[11px] tone-muted">{{ $k['sub'] }}</p>
            </div>
        @endforeach
    </div>
    @endif

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2 mb-6" data-no-unify>
        @foreach($tabs as $key => [$icon, $label])
            <a href="{{ route('facility.projects.commercial', [$project, 'tab' => $key]) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ $tab === $key ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $tab === $key ? 'color:var(--brand-bg) !important' : '' }}"><i class="fas {{ $icon }}"></i>{{ $label }}</a>
        @endforeach
    </div>

    @includeWhen($tab === 'boq', 'facility.projects.commercial._boq')
    @includeWhen($tab === 'certificates', 'facility.projects.commercial._certificates')
    @includeWhen($tab === 'variations', 'facility.projects.commercial._variations')
    @includeWhen($tab === 'subcontracts', 'facility.projects.commercial._subcontracts')
    @includeWhen($tab === 'schedule', 'facility.projects.commercial._schedule')
    @includeWhen($tab === 'advance', 'facility.projects.commercial._advance')
    @includeWhen($tab === 'costs' && $costs, 'facility.projects.commercial._costs')
    @includeWhen($tab === 'claims' && $claimsTab, 'facility.projects.commercial._claims', $claimsTab ?? [])
    @includeWhen($tab === 'schedule' && $cpm && !empty($cpm['rows']), 'facility.projects.commercial._gantt')
    @includeWhen($tab === 'schedule' && $cpm, 'facility.projects.commercial._cpm')
</div>
@endsection

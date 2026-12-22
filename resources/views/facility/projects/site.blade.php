@extends('facility.layouts.app')

@php
    $pt = $project->translations->firstWhere('locale', app()->getLocale()) ?? $project->translations->first();
    $fmt = fn ($v, $d = 2) => number_format((float) $v, $d);
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
    $me = auth()->user();
    $can = fn ($p) => \App\Support\FacilityAccess::can($me, $p);
    $boqLabel = fn ($i) => $i->code . ' — ' . \Illuminate\Support\Str::limit($i->tr('description'), 50);
    $status = fn ($s) => \App\Support\SiteLabels::status($s);
@endphp

@section('title', __('الموقع') . ' — ' . ($pt->title ?? ''))

@section('content')
<div class="field-screen container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <a href="{{ route('facility.projects.show', $project) }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ $pt->title ?? __('المشروع') }}</a>
            <h1 class="text-2xl font-bold">{{ __('الموقع') }}</h1>
            <p class="text-sm">{{ __('التقرير اليومي، ساعات المعدات، العهدة النقدية، والجودة والسلامة — وكل تكلفة تنزل على المشروع وبند جدول الكميات') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach([['facility.projects.commercial', 'fa-scale-unbalanced', 'الميزانية والتكلفة', [$project, 'tab' => 'costs']], ['facility.equipment.index', 'fa-truck-monster', 'المعدات والآليات', []], ['facility.warehouses.index', 'fa-warehouse', 'المستودعات', []], ['facility.petty-cash.index', 'fa-wallet', 'العهد النقدية', []], ['facility.hse.index', 'fa-helmet-safety', 'الجودة والسلامة', []]] as [$lr, $li, $ll, $lp])
                @if(\App\Support\FacilityAccess::canOpen($lr))
                    <a href="{{ route($lr, $lp) }}" class="btn btn-outline-primary btn-sm"><i class="fas {{ $li }} me-1"></i>{{ __($ll) }}</a>
                @endif
            @endforeach
        </div>
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="flex flex-wrap gap-2 mb-6" data-no-unify data-field-tabs>
        @foreach($tabs as $key => [$icon, $label])
            <a href="{{ route('facility.projects.site', [$project, 'tab' => $key]) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ $tab === $key ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $tab === $key ? 'color:var(--brand-bg) !important' : '' }}"><i class="fas {{ $icon }}"></i>{{ __($label) }}</a>
        @endforeach
    </div>

    @include('facility.projects.site._' . $tab)
</div>
@endsection

@extends('facility.layouts.app')

@section('title', __('خريطة الإشغال'))


@push('styles')
<style>
/* one brand hue: states differ by fill, outline and icon; late uses the shared late tone */
.om-key { display:inline-flex; align-items:center; gap:.35rem; padding:.15rem .55rem; border-radius:.4rem; }
.om-tile.om-occupied, .om-key.om-occupied { background:var(--brand-brown) !important; color:#fff !important; }
.om-tile.om-reserved, .om-key.om-reserved { background:#fff !important; color:var(--brand-brown) !important; border:2px dashed var(--brand-brown) !important; }
.om-tile.om-vacant, .om-key.om-vacant { background:#fff !important; color:inherit !important; border:1px solid var(--bs-border-color, #dee2e6) !important; }
.om-tile.om-sold, .om-key.om-sold { background:var(--bs-light, #f1f3f5) !important; color:var(--bs-secondary-color, #6c757d) !important; border:1px dashed var(--bs-border-color, #dee2e6) !important; }
.om-tile.om-overdue, .om-key.om-overdue { background:var(--bs-danger-bg-subtle) !important; color:var(--bs-danger-text-emphasis) !important; border:2px solid currentColor !important; }
</style>
@endpush
@section('content')
<div class="container-fluid">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('خريطة الإشغال') }}</h1>
            <span class="text-muted small">{{ __('حالة كل وحدة بنظرة واحدة') }}</span>
        </div>
        <a href="{{ route('facility.products.timeline', ['parent_id' => $selected?->id]) }}" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-chart-gantt me-1"></i> {{ __('الجدول الزمني') }}
        </a>
        <form method="GET" class="d-flex gap-2">
            <select name="parent_id" class="form-select form-select-sm" style="min-width:220px" onchange="this.form.submit()">
                @foreach($parents as $p)
                    <option value="{{ $p->id }}" @selected($selected && $selected->id === $p->id)>
                        {{ $p->getTranslatedTitle() ?? '#'.$p->id }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    {{-- مفتاح الألوان --}}
    <div class="d-flex gap-3 mb-3 flex-wrap small">
        <span class="om-key om-occupied"><i class="fas fa-user-check"></i> {{ __('مشغولة') }}</span>
        <span class="om-key om-reserved"><i class="fas fa-calendar-check"></i> {{ __('محجوزة بعقد لم يبدأ') }}</span>
        <span class="om-key om-vacant"><i class="fas fa-door-open"></i> {{ __('شاغرة') }}</span>
        <span class="om-key om-sold"><i class="fas fa-handshake"></i> {{ __('مباعة') }}</span>
        <span class="om-key om-overdue"><i class="fas fa-triangle-exclamation"></i> {{ __('دفعة متأخرة') }}</span>
        <span><i class="fas fa-screwdriver-wrench"></i> {{ __('صيانة مفتوحة') }}</span>
    </div>

    @if($selected)
        @php
            $occ = $tiles->where('state', 'occupied')->count();
            $vac = $tiles->where('state', 'vacant')->count();
            $ovd = $tiles->where('state', 'overdue')->count();
            $res = $tiles->where('state', 'reserved')->count();
            $sold = $tiles->where('state', 'sold')->count();
        @endphp
        <div class="d-flex gap-3 mb-3 flex-wrap">
            <span class="badge bg-light text-dark border">{{ $selected->getTranslatedTitle() }}</span>
            <span class="text-muted small">{{ $tiles->count() }} {{ __('وحدة —') }} {{ $occ }} {{ __('مشغولة،') }} @if($res){{ $res }} {{ __('محجوزة،') }} @endif{{ $vac }} {{ __('شاغرة،') }} {{ $ovd }} {{ __('متأخرة') }}@if($sold)، {{ $sold }} {{ __('مباعة') }}@endif</span>
        </div>

        <div class="row g-2">
            @forelse($tiles as $tile)
                @php
                    $stateIcon = ['occupied' => 'fa-user-check', 'reserved' => 'fa-calendar-check', 'vacant' => 'fa-door-open', 'overdue' => 'fa-triangle-exclamation', 'sold' => 'fa-handshake'][$tile->state];
                    $stateLabel = ['occupied' => __('مشغولة'), 'reserved' => __('محجوزة'), 'vacant' => __('شاغرة'), 'overdue' => __('دفعة متأخرة'), 'sold' => __('مباعة')][$tile->state];
                @endphp
                <div class="col-6 col-md-4 col-lg-3 col-xl-2">
                    <a href="{{ route('facility.products.manage', $tile->unit) }}" class="text-decoration-none">
                        <div class="card om-tile om-{{ $tile->state }} shadow-sm h-100" style="min-height:110px" title="{{ $stateLabel }}">
                            <div class="card-body p-2 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="fw-semibold small">
                                        {{ $tile->unit->getTranslatedTitle() ?? '#'.$tile->unit->id }}
                                    </div>
                                    <span><i class="fas {{ $stateIcon }}" aria-label="{{ $stateLabel }}"></i>
                                    @if($tile->maintenance)
                                        <i class="fas fa-screwdriver-wrench" title="{{ __('صيانة مفتوحة') }}"></i>
                                    @endif
                                    </span>
                                </div>
                                <div class="mt-auto pt-2" style="font-size:.72rem; opacity:.9">
                                    @if($tile->contract)
                                        <div>{{ $tile->contract->tenant?->getTranslatedName() ?? $tile->contract->user?->name ?? '—' }}</div>
                                        <div class="text-nowrap">{{ number_format($tile->contract->total_amount, 0) }} {{ __('ر.س') }}</div>
                                        @if($tile->state === 'reserved')<div>{{ __('يبدأ') }} {{ $tile->contract->start_date->format('Y-m-d') }}</div>@endif
                                    @else
                                        <div>{{ $tile->state === 'sold' ? __('مباعة') : ($tile->unit->price ? number_format($tile->unit->price) . __(' ر.س') : __('شاغرة')) }}</div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            @empty
                <div class="col-12 text-muted text-center py-5">{{ __('هذا الأصل لا يحتوي وحدات') }}</div>
            @endforelse
        </div>
    @else
        <div class="alert alert-info">
            {{ __('لا توجد أصول بوحدات بعد. أنشئ عقارا (مشروع/عمارة) ثم أضف له وحدات كمنتجات تابعة.') }}
        </div>
    @endif
</div>
@endsection

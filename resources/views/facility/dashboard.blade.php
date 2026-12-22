@extends('facility.layouts.app')

@section('title', __('facility.dashboard.title'))

@push('styles')
<style>
    .dash-hero {
        background: linear-gradient(135deg, var(--brand-brown) 0%, color-mix(in srgb, var(--brand-brown) 80%, #000) 100%);
        border-radius: 1rem;
        color: var(--brand-bg);
        position: relative;
        overflow: hidden;
    }
    .dash-hero::before {
        content: '';
        position: absolute;
        inset-inline-end: -60px;
        top: -60px;
        width: 240px;
        height: 240px;
        border-radius: 50%;
        background: rgba(255,255,255,.08);
    }
    .dash-hero::after {
        content: '';
        position: absolute;
        inset-inline-end: 40px;
        bottom: -80px;
        width: 160px;
        height: 160px;
        border-radius: 50%;
        background: rgba(255,255,255,.06);
    }
    .dash-hero .hero-num { font-size: 2.6rem; font-weight: 800; letter-spacing: -.5px; line-height: 1; }
    .dash-hero .hero-sub { font-size: .85rem; opacity: .8; }
    .dash-hero .delta { font-size: .8rem; font-weight: 700; padding: .25rem .6rem; border-radius: 999px; background: rgba(255,255,255,.18); }
    .kpi-mini {
        background: rgba(255,255,255,.1);
        border-radius: .75rem;
        padding: .8rem 1rem;
        backdrop-filter: blur(4px);
    }
    /* Subcontracting (execution requests) strip: secondary to the owner summary above, so compact and calm */
    .contracting-hero {
        background: rgba(var(--brand-brown-rgb), .07);
        border: 1px solid var(--brand-border);
        color: var(--brand-fg);
        padding: 1rem 1.25rem !important;
    }
    .contracting-hero::before, .contracting-hero::after { display: none; }
    .contracting-hero .hero-num { font-size: 1.6rem; color: var(--brand-brown); }
    .contracting-hero .hero-sub { opacity: 1; color: var(--brand-muted); }
    .contracting-hero .kpi-mini { background: var(--brand-bg); border: 1px solid var(--brand-border); padding: .55rem .75rem; }
    .contracting-hero .kpi-mini .v { color: var(--brand-fg); }
    .contracting-hero a.text-white { color: var(--brand-fg) !important; }
    .kpi-mini .v { font-size: 1.15rem; font-weight: 800; }
    .kpi-mini .l { font-size: .72rem; opacity: .75; }
    .stat-card {
        border: none;
        border-radius: .9rem;
        box-shadow: 0 1px 3px rgba(0,0,0,.06);
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.08); }
    .stat-card .icon-wrap {
        width: 42px; height: 42px; border-radius: .7rem;
        display: flex; align-items: center; justify-content: center; font-size: 1.05rem;
    }
    .stat-card .v { font-size: 1.4rem; font-weight: 800; line-height: 1.1; }
    .stat-card .l { font-size: .78rem; color: var(--bs-secondary-color); }
    .chart-box { position: relative; height: 240px; }
    .feed-item { display: flex; align-items: flex-start; gap: .7rem; padding: .55rem 0; }
    .feed-item + .feed-item { border-top: 1px solid var(--bs-border-color-translucent); }
    .feed-icon {
        width: 32px; height: 32px; border-radius: .55rem; flex-shrink: 0;
        display: flex; align-items: center; justify-content: center; font-size: .8rem;
    }
    .progress-thin { height: 10px; border-radius: 999px; }
    .agenda-item { display: flex; align-items: center; gap: .6rem; padding: .45rem 0; }
    .agenda-item + .agenda-item { border-top: 1px dashed var(--bs-border-color-translucent); }
    .agenda-time { min-width: 62px; text-align: center; }
    .action-chip { transition: background .12s ease, border-color .12s ease; }
    .action-chip:hover { background: var(--bs-light); border-color: var(--bs-secondary) !important; }
    @media (max-width: 991.98px) {
        .dash-hero .hero-num { font-size: 2rem; }
        .kpi-mini { padding: .55rem .5rem; text-align: center; }
        .kpi-mini .v { font-size: 1rem; }
        .kpi-mini .l { font-size: .62rem; }
    }
</style>
@endpush

@section('content')
<div class="container-fluid fd-classic">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            @php $hasRealName = preg_match('/\p{L}/u', (string) auth()->user()->name); @endphp
            <h1 class="h4 fw-bold mb-1">{{ __('مرحبا،') }} {{ $hasRealName ? auth()->user()->name : ($facility?->name ?? '') }}</h1>
            @unless($hasRealName)<a href="{{ route('facility.profile') }}" class="text-xs tone-text"><i class="fas fa-user-pen ml-1"></i>{{ __('أضف اسمك بدل رقم الجوال') }}</a>@endunless
            <div class="text-muted small">{{ now()->translatedFormat('l d F Y') }}@if($hasRealName) · {{ $facility?->name }}@endif</div>
        </div>

    </div>

    {{-- تنبيهات عاجلة --}}
    @php $receivables = $stats['receivables_due'] ?? 0; @endphp
    @if(!$isContracting && ($stats['overdue_contracts'] ?? 0) > 0)
        <div class="alert alert-danger d-flex align-items-center gap-2 mb-4 border-0 shadow-sm">
            <i class="fas fa-exclamation-circle fs-5"></i>
            <span>
                {{ __('لديك') }} {{ $stats['overdue_contracts'] }} {{ __('عقد بدفعات متأخرة') }}
                @if($receivables > 0)
                    {{ __('— ذمم مستحقة بقيمة') }} {{ number_format($receivables, 0) }} {{ __('ر.س') }}
                @endif
            </span>
            <a href="{{ route('facility.contracts.index') }}" class="ms-auto btn btn-sm btn-danger">{{ __('عرض العقود') }}</a>
        </div>
    @endif

    {{-- يحتاج إجراء --}}
    @php
        $facilityActions = [];
        if ($isRealEstate && ($stats['new_leads'] ?? 0) > 0) {
            $facilityActions[] = ['icon' => 'fa-user-plus', 'color' => 'primary', 'count' => $stats['new_leads'], 'label' => __('facility.sidebar.leads') . __(' — جدد'), 'url' => route('facility.leads.index')];
        }
        if ($isRealEstate && ($stats['due_followups'] ?? 0) > 0) {
            $facilityActions[] = ['icon' => 'fa-phone', 'color' => 'warning', 'count' => $stats['due_followups'], 'label' => __('متابعات مستحقة اليوم'), 'url' => route('facility.leads.index')];
        }
        if ($isContracting && ($stats['open_execution_requests'] ?? 0) > 0) {
            $facilityActions[] = ['icon' => 'fa-gavel', 'color' => 'info', 'count' => $stats['open_execution_requests'], 'label' => __('facility.dashboard.open_execution_requests'), 'url' => route('facility.execution-requests.workspace')];
        }
        if ($isContracting && ($stats['pending_execution_bids'] ?? 0) > 0) {
            $facilityActions[] = ['icon' => 'fa-inbox', 'color' => 'success', 'count' => $stats['pending_execution_bids'], 'label' => __('عروض أسعار بانتظار مراجعتك'), 'url' => route('facility.execution-requests.workspace')];
        }
        if (($stats['unread_notifications'] ?? 0) > 0) {
            $facilityActions[] = ['icon' => 'fa-bell', 'color' => 'danger', 'count' => $stats['unread_notifications'], 'label' => __('facility.sidebar.notifications') . __(' غير مقروءة'), 'url' => route('facility.notifications')];
        }
    @endphp
    @php
        // Contracting and holding companies get one follow-up list (in the owner summary) instead of chips, banners and suggestion cards
        $extraFollow = collect();
        if ($isContracting) {
            foreach ($facilityActions as $item) {
                $extraFollow->push(['icon' => $item['icon'], 'alert' => false, 'text' => $item['label'] . ' (' . $item['count'] . ')', 'url' => $item['url']]);
            }
            foreach (($stats['suggestions'] ?? collect()) as $sg) {
                if ($sg->method === 'GET') {
                    $extraFollow->push(['icon' => $sg->icon, 'alert' => $sg->color === 'danger', 'text' => $sg->text, 'url' => $sg->url]);
                }
            }
            $facilityActions = [];
        }
        $followDeveloper = $isContracting ? \App\Support\DashboardFollowUps::developer($developer ?? null) : collect();
    @endphp
    @if(count($facilityActions))
        <div class="card border-0 shadow-sm mb-4" style="border-inline-start: 4px solid var(--bs-warning);">
            <div class="card-body py-2 px-3 d-flex align-items-center gap-2 flex-wrap">
                <span class="fw-bold text-nowrap"><i class="fas fa-circle-exclamation text-warning me-1"></i>{{ __('يحتاج إجراء:') }}</span>
                @foreach($facilityActions as $item)
                    <a href="{{ $item['url'] }}" class="action-chip d-inline-flex align-items-center gap-2 text-decoration-none text-dark border rounded-pill px-3 py-1">
                        <i class="fas {{ $item['icon'] }} text-{{ $item['color'] }}"></i>
                        <span class="small">{{ $item['label'] }}</span>
                        <span class="badge text-bg-{{ $item['color'] }} rounded-pill">{{ $item['count'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if($isContracting)
        @include('facility.dashboard._contracting_owner', ['extraFollow' => $followDeveloper->concat($extraFollow)])
    @endif

    @if($developer ?? null)
        @include('facility.dashboard._developer', ['mergedFollow' => $isContracting])
    @endif

    {{-- ====== قسم العقارات ====== --}}
    @if($isRealEstate)
        @php
            $collected = $stats['collected_month'] ?? 0;
            $prev = $stats['collected_prev_month'] ?? 0;
            $delta = $prev > 0 ? round(($collected - $prev) / $prev * 100) : null;
            $target = $stats['collection_target'] ?? null;
            $pct = $target ? min(100, round($collected / max($target, 1) * 100)) : null;
        @endphp

        {{-- بطاقة البطل المالية --}}
        @unless($isContracting)
        <div class="dash-hero p-4 mb-4">
            <div class="row align-items-center g-4">
                <div class="col-lg-5">
                    <div class="hero-sub mb-2"><i class="fas fa-money-bill-wave me-1"></i>{{ __('تحصيل') }} {{ now()->translatedFormat('F Y') }}</div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="hero-num">{{ number_format($collected, 0) }}</div>
                        <div>
                            <div class="hero-sub">{{ __('ر.س') }}</div>
                            @if($delta !== null)
                                <span class="delta">
                                    <i class="fas fa-arrow-{{ $delta >= 0 ? 'up' : 'down' }} me-1"></i>{{ abs($delta) }}{{ __('% عن الشهر الماضي') }}
                                </span>
                            @endif
                        </div>
                    </div>
                    @if($target)
                        <div class="mt-3" style="max-width:320px">
                            <div class="d-flex justify-content-between hero-sub mb-1">
                                <span>{{ __('هدف التحصيل') }}</span>
                                <span>{{ number_format($collected,0) }} / {{ number_format($target,0) }}</span>
                            </div>
                            <div class="progress progress-thin bg-white bg-opacity-25">
                                <div class="progress-bar bg-warning" style="width:{{ $pct }}%"></div>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="col-lg-7">
                    <div class="row g-2">
                        <div class="col-6 col-md-3">
                            <a href="{{ route('facility.invoices.index') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('ذمم مستحقة') }}</div>
                                    <div class="v">{{ number_format($receivables, 0) }}</div>
                                </div>
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="{{ route('facility.invoices.index') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('متوقع هذا الشهر') }}</div>
                                    <div class="v">{{ number_format($stats['expected_next_month'] ?? 0, 0) }}</div>
                                </div>
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="{{ route('facility.contracts.index') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('عقود نشطة') }}</div>
                                    <div class="v">{{ $stats['active_contracts'] ?? 0 }}</div>
                                </div>
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="{{ route('facility.products.index') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('نسبة الإشغال') }}</div>
                                    <div class="v">{{ round(($stats['occupancy']['rented'] ?? 0) / max($stats['occupancy']['total'] ?? 1, 1) * 100) }}%</div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endunless

        {{-- الرسوم البيانية --}}
        <div class="row g-3 mb-4">
            <div class="col-lg-7">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent fw-bold d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-chart-line me-2 text-primary"></i>{{ __('اتجاه التحصيل — آخر 6 أشهر') }}</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-box"><canvas id="revenueChart"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="row g-3 h-100">
                    <div class="col-12">
                        <div class="card stat-card h-100">
                            <div class="card-header bg-transparent fw-bold"><i class="fas fa-chart-pie me-2 text-success"></i>{{ __('العقود حسب الحالة') }}</div>
                            <div class="card-body">
                                <div class="chart-box" style="height:190px"><canvas id="contractsChart"></canvas></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- اقتراحات ذكية --}}
        @if(!$isContracting && !empty($stats['suggestions']) && $stats['suggestions']->count())
            <div class="card stat-card mb-4" style="border-inline-start:4px solid var(--brand-brown)">
                <div class="card-header bg-transparent d-flex align-items-center gap-2">
                    <i class="fas fa-wand-magic-sparkles" style="color:var(--brand-brown)"></i>
                    <span class="fw-bold">{{ __('اقتراحات ذكية') }}</span>
                    <span class="text-muted small">{{ __('— إجراءات يحتاجها عملك الآن') }}</span>
                </div>
                <div class="card-body pt-2">
                    @foreach($stats['suggestions'] as $s)
                        <div class="d-flex align-items-center gap-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                            <i class="fas {{ $s->icon }} text-{{ $s->color }} fs-5"></i>
                            <span class="flex-grow-1 small">{{ $s->text }}</span>
                            @if($s->method === 'POST')
                                <form method="POST" action="{{ $s->url }}">@csrf
                                    <button class="btn btn-sm btn-outline-{{ $s->color }} text-nowrap">{{ $s->action }}</button>
                                </form>
                            @else
                                <a href="{{ $s->url }}" class="btn btn-sm btn-outline-{{ $s->color }} text-nowrap">{{ $s->action }}</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- KPIs تشغيلية --}}
        <div class="row g-3 mb-4">
            @php
                $kpis = [
                    ['l' => __('العقارات'), 'v' => $stats['total_properties'] ?? 0, 'i' => 'fa-building', 'c' => 'primary', 'r' => route('facility.products.index')],
                    ['l' => __('المستأجرين'), 'v' => $stats['total_tenants'] ?? 0, 'i' => 'fa-user-check', 'c' => 'info', 'r' => route('facility.tenants.index')],
                    ['l' => __('طلبات المعاينة'), 'v' => $stats['total_bookings'] ?? 0, 'i' => 'fa-calendar-check', 'c' => 'warning', 'r' => route('facility.bookings.index')],
                    ['l' => __('عملاء محتملون جدد'), 'v' => $stats['new_leads'] ?? 0, 'i' => 'fa-user-tag', 'c' => 'purple', 'r' => route('facility.leads.index')],
                    ['l' => __('متابعات مستحقة'), 'v' => $stats['due_followups'] ?? 0, 'i' => 'fa-phone', 'c' => 'danger', 'r' => route('facility.leads.index')],
                    ['l' => __('معاينات اليوم'), 'v' => $stats['today_viewings'] ?? 0, 'i' => 'fa-calendar-day', 'c' => 'success', 'r' => route('facility.bookings.calendar')],
                ];
            @endphp
            @foreach($kpis as $k)
                <div class="col-6 col-md-4 col-xl-2">
                    <a href="{{ $k['r'] }}" class="text-decoration-none">
                        <div class="card stat-card h-100">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="icon-wrap bg-{{ $k['c'] === 'purple' ? 'primary' : $k['c'] }}-subtle text-{{ $k['c'] === 'purple' ? 'primary' : $k['c'] }}" @if($k['c']==='purple') style="color:var(--brand-brown) !important;background:rgba(var(--brand-brown-rgb),.12)"@endif>
                                        <i class="fas {{ $k['i'] }}"></i>
                                    </div>
                                    <div>
                                        <div class="v text-dark">{{ $k['v'] }}</div>
                                        <div class="l">{{ $k['l'] }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        {{-- أجندة اليوم + الأعلاف الموحدة --}}
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent fw-bold"><i class="fas fa-calendar-day me-2 text-info"></i>{{ __('أجندة اليوم') }}</div>
                    <div class="card-body">
                        <div class="text-muted small fw-semibold mb-2">{{ __('معاينات اليوم') }}</div>
                        @forelse($stats['today_viewings_list'] ?? [] as $v)
                            <a href="{{ route('facility.bookings.show', $v) }}" class="d-block text-decoration-none agenda-item">
                                <span class="badge bg-info agenda-time">{{ $v->preferred_time ?: '—' }}</span>
                                <div class="flex-grow-1">
                                    <div class="text-dark small fw-semibold">{{ $v->user->name ?? $v->name ?? __('زائر') }}</div>
                                    <div class="text-muted small text-truncate">{{ $v->product?->getTranslatedTitle() ?? '' }}</div>
                                </div>
                            </a>
                        @empty
                            <div class="text-muted small mb-3">{{ __('لا معاينات اليوم') }}</div>
                        @endforelse

                        <div class="text-muted small fw-semibold mb-2 mt-3">{{ __('متابعات مستحقة') }}</div>
                        @forelse($stats['due_followups_list'] ?? [] as $f)
                            <a href="{{ route('facility.leads.show', $f->lead_id) }}" class="d-block text-decoration-none agenda-item">
                                <span class="badge bg-danger agenda-time">{{ $f->follow_up_at?->format('H:i') }}</span>
                                <div class="flex-grow-1">
                                    <div class="text-dark small fw-semibold">{{ $f->lead?->name }}</div>
                                    <div class="text-muted small" dir="ltr">{{ $f->lead?->phone }}</div>
                                </div>
                            </a>
                        @empty
                            <div class="text-muted small">{{ __('لا متابعات مستحقة') }}</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="fas fa-file-signature me-2 text-primary"></i>{{ __('آخر العقود') }}</span>
                        <a href="{{ route('facility.contracts.index') }}" class="text-primary small">{{ __('الكل') }}</a>
                    </div>
                    <div class="card-body">
                        @forelse($stats['recent_contracts'] ?? [] as $contract)
                            <a href="{{ route('facility.contracts.show', $contract) }}" class="d-flex text-decoration-none feed-item">
                                <div class="feed-icon bg-primary-subtle text-primary"><i class="fas fa-file-signature"></i></div>
                                <div class="flex-grow-1" style="min-width:0">
                                    <div class="fw-semibold text-dark small text-truncate" dir="ltr" style="text-align:end">{{ $contract->contract_number ?? (__('عقد #') . $contract->id) }}</div>
                                    <div class="text-muted small">
                                        {{ $contract->tenant?->getTranslatedName() ?? $contract->user?->name ?? ($contract->client_name ?: '—') }}
                                        · {{ number_format($contract->total_amount ?? 0, 0) }} {{ __('ر.س') }}
                                    </div>
                                </div>
                                <span class="text-muted text-nowrap" style="font-size:.7rem">{{ $contract->created_at?->diffForHumans() }}</span>
                            </a>
                        @empty
                            <div class="text-muted small">{{ __('لا توجد عقود بعد') }}</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent fw-bold"><i class="fas fa-bolt me-2 text-warning"></i>{{ __('آخر الأحداث') }}</div>
                    <div class="card-body">
                        @forelse($stats['recent_activity'] ?? [] as $ev)
                            <div class="feed-item">
                                <div class="feed-icon bg-{{ $ev->color }}-subtle text-{{ $ev->color }}"><i class="fas {{ $ev->icon }}"></i></div>
                                <span class="small flex-grow-1">{{ $ev->text }}</span>
                                <span class="text-muted text-nowrap" style="font-size:.7rem">{{ $ev->time?->diffForHumans() }}</span>
                            </div>
                        @empty
                            <div class="text-muted small">{{ __('لا أحداث') }}</div>
                        @endforelse

                        @if(isset($stats['recent_tasks']) && $stats['recent_tasks']->count())
                            <div class="text-muted small fw-semibold mt-3 mb-1 pt-2 border-top">{{ __('facility.dashboard.recent_tasks') }}</div>
                            @foreach($stats['recent_tasks']->take(3) as $task)
                                <div class="feed-item">
                                    <div class="feed-icon bg-secondary-subtle text-secondary"><i class="fas fa-tasks"></i></div>
                                    <div class="flex-grow-1">
                                        <div class="small fw-semibold">{{ $task->getTranslatedName() ?: (\Illuminate\Support\Facades\Lang::has('enums.task_type.' . $task->type) ? __('enums.task_type.' . $task->type) : ('#' . $task->id)) }}</div>
                                        <div class="text-muted small">{{ $task->assignedTo->name ?? __('facility.dashboard.unassigned') }}</div>
                                    </div>
                                    <span class="text-muted text-nowrap" style="font-size:.7rem">{{ $task->created_at->diffForHumans() }}</span>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- إجراءات سريعة --}}
        @unless($isContracting)
        <div class="card stat-card mb-4">
            <div class="card-header bg-transparent fw-bold"><i class="fas fa-bolt me-2 text-warning"></i>{{ __('إجراءات سريعة') }}</div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-primary w-100" href="{{ route('facility.products.create') }}"><i class="fas fa-plus me-1"></i>{{ __('إضافة عقار') }}</a>
                    </div>
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-success w-100" href="{{ route('facility.tenants.create') }}"><i class="fas fa-user-plus me-1"></i>{{ __('مستأجر جديد') }}</a>
                    </div>
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-info w-100" href="{{ route('facility.contracts.create') }}"><i class="fas fa-file-signature me-1"></i>{{ __('إنشاء عقد') }}</a>
                    </div>
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-warning w-100" href="{{ route('facility.bookings.calendar') }}"><i class="fas fa-calendar-days me-1"></i>{{ __('تقويم المعاينات') }}</a>
                    </div>
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-dark w-100" href="{{ route('facility.leads.create') }}"><i class="fas fa-user-tag me-1"></i>{{ __('عميل محتمل') }}</a>
                    </div>
                    <div class="col-6 col-md-4 col-xxl-2">
                        <a class="btn btn-outline-secondary w-100" href="{{ route('facility.invoices.create') }}"><i class="fas fa-file-invoice me-1"></i>{{ __('فاتورة جديدة') }}</a>
                    </div>
                </div>
            </div>
        </div>
        @endunless
    @endif

    {{-- ====== قسم المقاولات ====== --}}
    @if($isContracting)
        @php
            $openReqs = $stats['open_execution_requests'] ?? 0;
            $totalReqs = $stats['total_execution_requests'] ?? 0;
            $pendingBids = $stats['pending_execution_bids'] ?? 0;
            $totalBids = $stats['total_execution_bids_received'] ?? 0;

            $reqStatusMap = [
                'draft' => [__('مسودة'), 'secondary'],
                'open' => [__('مفتوح'), 'primary'],
                'in_review' => [__('قيد المراجعة'), 'info'],
                'in_progress' => [__('قيد التنفيذ'), 'warning'],
                'awarded' => [__('تمت الترسية'), 'success'],
                'completed' => [__('مكتمل'), 'success'],
                'closed' => [__('مغلق'), 'dark'],
                'cancelled' => [__('ملغي'), 'danger'],
            ];
            $bidStatusMap = [
                'pending' => [__('بانتظار المراجعة'), 'warning'],
                'accepted' => [__('مقبول'), 'success'],
                'rejected' => [__('مرفوض'), 'danger'],
                'withdrawn' => [__('منسحب'), 'secondary'],
            ];
        @endphp

        {{-- بطاقة البطل --}}
        <div class="dash-hero contracting-hero p-4 mb-4">
            <div class="row align-items-center g-4">
                <div class="col-lg-5">
                    <div class="hero-sub mb-2"><i class="fas fa-helmet-safety me-1"></i>{{ __('نشاطك في المقاولات') }}</div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="hero-num">{{ $openReqs }}</div>
                        <div class="hero-sub">{{ __('طلب تنفيذ مفتوح حاليا') }}<br>{{ __('من أصل') }} {{ $totalReqs }} {{ __('طلب') }}</div>
                    </div>
                    <div class="d-flex gap-2 mt-3 flex-wrap">
                        <a href="{{ route('facility.execution-requests.create') }}" class="btn btn-sm tone-solid"><i class="fas fa-plus me-1"></i>{{ __('طلب تنفيذ جديد') }}</a>
                        <a href="{{ route('facility.execution-requests.workspace') }}" class="btn btn-sm tone-outline">{{ __('facility.dashboard.workspace') }}</a>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="row g-2">
                        <div class="col-4">
                            <a href="{{ route('facility.execution-requests.index') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('facility.dashboard.total_execution_requests') }}</div>
                                    <div class="v">{{ $totalReqs }}</div>
                                </div>
                            </a>
                        </div>
                        <div class="col-4">
                            <a href="{{ route('facility.execution-requests.workspace') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('facility.dashboard.total_bids_received') }}</div>
                                    <div class="v">{{ $totalBids }}</div>
                                </div>
                            </a>
                        </div>
                        <div class="col-4">
                            <a href="{{ route('facility.execution-requests.workspace') }}" class="text-decoration-none text-white">
                                <div class="kpi-mini">
                                    <div class="l">{{ __('عروض بانتظارك') }}</div>
                                    <div class="v">{{ $pendingBids }}</div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="fas fa-gavel me-2 text-primary"></i>{{ __('facility.dashboard.recent_execution_requests_title') }}</span>
                        <a href="{{ route('facility.execution-requests.index') }}" class="text-primary small">{{ __('الكل') }}</a>
                    </div>
                    <div class="card-body">
                        @forelse($stats['recent_execution_requests'] ?? [] as $req)
                            @php
                                $t = $req->translations->firstWhere('locale', app()->getLocale()) ?? $req->translations->first();
                                [$stLabel, $stColor] = $reqStatusMap[$req->status] ?? [$req->status, 'secondary'];
                            @endphp
                            <a href="{{ route('facility.execution-requests.show', $req) }}" class="d-flex text-decoration-none feed-item">
                                <div class="feed-icon bg-primary-subtle text-primary"><i class="fas fa-gavel"></i></div>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold text-dark small">{{ $t->title ?? ('#' . $req->id) }}</div>
                                    <span class="badge bg-{{ $stColor }}-subtle text-{{ $stColor }}">{{ $stLabel }}</span>
                                </div>
                                <span class="text-muted text-nowrap" style="font-size:.7rem">{{ $req->created_at?->diffForHumans() }}</span>
                            </a>
                        @empty
                            <div class="text-center text-muted py-4">
                                <i class="fas fa-gavel fa-2x mb-2 opacity-25"></i>
                                <div class="small mb-2">{{ __('facility.dashboard.no_recent_execution_requests') }}</div>
                                <a href="{{ route('facility.execution-requests.create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>{{ __('أنشئ أول طلب') }}</a>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card stat-card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="fas fa-inbox me-2 text-success"></i>{{ __('آخر العروض المستلمة') }}</span>
                        <a href="{{ route('facility.execution-requests.workspace') }}" class="text-primary small">{{ __('الكل') }}</a>
                    </div>
                    <div class="card-body">
                        @forelse($stats['recent_execution_bids'] ?? [] as $bid)
                            @php
                                $bt = $bid->request?->translations->firstWhere('locale', app()->getLocale()) ?? $bid->request?->translations->first();
                                [$bsLabel, $bsColor] = $bidStatusMap[$bid->status] ?? [$bid->status, 'secondary'];
                            @endphp
                            <a href="{{ route('facility.execution-requests.show', $bid->execution_request_id) }}" class="d-flex text-decoration-none feed-item">
                                <div class="feed-icon bg-{{ $bsColor }}-subtle text-{{ $bsColor }}"><i class="fas fa-file-invoice-dollar"></i></div>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold text-dark small">{{ $bid->executorFacility?->name ?? $bid->executorUser?->name ?? __('منفذ') }}</div>
                                    <div class="text-muted small">
                                        {{ number_format($bid->price_total ?? 0, 0) }} {{ in_array($bid->currency, [null, '', 'SAR'], true) ? __('ر.س') : $bid->currency }}
                                        · {{ $bt->title ?? (__('طلب #') . $bid->execution_request_id) }}
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-{{ $bsColor }}-subtle text-{{ $bsColor }}">{{ $bsLabel }}</span>
                                    <div class="text-muted mt-1" style="font-size:.7rem">{{ $bid->created_at?->diffForHumans() }}</div>
                                </div>
                            </a>
                        @empty
                            <div class="text-center text-muted py-4">
                                <i class="fas fa-inbox fa-2x mb-2 opacity-25"></i>
                                <div class="small">{{ __('لا توجد عروض مستلمة بعد') }}</div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- الإجراءات السريعة صارت في ملخص صاحب الشركة أعلى الصفحة (_contracting_owner) --}}
    @endif
</div>
@endsection

@push('scripts')
@if($isRealEstate)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
(function () {
    const trend = @json($stats['revenue_trend'] ?? []);
    const months = Object.keys(trend);
    const labels = months.map(m => {
        const [y, mo] = m.split('-');
        return new Date(y, mo - 1).toLocaleDateString('{{ app()->getLocale() }}', { month: 'short' });
    });

    const ctx = document.getElementById('revenueChart');
    if (ctx) {
        const gradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 240);
        gradient.addColorStop(0, 'rgba(13,110,253,.25)');
        gradient.addColorStop(1, 'rgba(13,110,253,0)');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    data: Object.values(trend),
                    borderColor: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(),
                    backgroundColor: gradient,
                    fill: true,
                    tension: .4,
                    pointRadius: 4,
                    pointBackgroundColor: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(),
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { callback: v => new Intl.NumberFormat('{{ app()->getLocale() }}', { notation: 'compact' }).format(v) } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    const cbs = @json($stats['contracts_by_status'] ?? []);
    const cctx = document.getElementById('contractsChart');
    if (cctx) {
        const colors = { draft: getComputedStyle(document.documentElement).getPropertyValue('--brand-muted').trim(), active: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(), completed: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(), cancelled: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(), expired: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(), terminated: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim() };
        const statusLabels = { draft: @js(__('مسودة')), active: @js(__('نشط')), completed: @js(__('مكتمل')), cancelled: @js(__('ملغي')), expired: @js(__('منتهي')), terminated: @js(__('مفسوخ')) };
        new Chart(cctx, {
            type: 'doughnut',
            data: {
                labels: Object.keys(cbs).map(s => statusLabels[s] || s),
                datasets: [{
                    data: Object.values(cbs),
                    backgroundColor: Object.keys(cbs).map(s => colors[s] || getComputedStyle(document.documentElement).getPropertyValue('--brand-muted').trim()),
                    borderWidth: 0,
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '65%',
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } }
            }
        });
    }
})();
</script>
@endif
@endpush

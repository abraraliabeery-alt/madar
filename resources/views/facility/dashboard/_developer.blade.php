{{-- ملخص المطور العقاري: الوحدات المباعة والمتبقية، المبيعات والتحصيل، الأقساط المتأخرة، حساب الضمان، ونسب الإنجاز --}}
@php
    $showGross = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.view');
    $d = $developer;
    $money = fn ($v) => number_format((float) $v, 0);
    $u = $d['units'];
    $soldUnits = $u['sold'] + $u['handed_over'];
    $collectPct = $d['sales_value'] > 0 ? round($d['collected'] / $d['sales_value'] * 100) : 0;
    $reIndex = route('facility.accounting.real-estate.index');
    $devKpis = [
        ['icon' => 'fa-city', 'alert' => false, 'value' => $soldUnits . ' / ' . $u['total'], 'label' => __('الوحدات المباعة'),
            'sub' => __('محجوزة') . ' ' . $u['reserved'] . ' · ' . __('متاحة') . ' ' . $u['available'], 'url' => $reIndex],
        ['icon' => 'fa-file-signature', 'alert' => false, 'value' => $money($d['month_sales_value']), 'unit' => __('ر.س'), 'label' => __('مبيعات هذا الشهر'),
            'sub' => __('عقود') . ' ' . $d['month_sales_count'] . ' · ' . __('الإجمالي') . ' ' . $money($d['sales_value']), 'url' => $reIndex],
        ['icon' => 'fa-hand-holding-dollar', 'alert' => $d['overdue_amount'] > 0, 'value' => $money($d['collected']), 'unit' => __('ر.س'), 'label' => __('المحصل من المشترين'),
            'sub' => $d['overdue_amount'] > 0 ? __('أقساط متأخرة') . ' ' . $money($d['overdue_amount']) : __('المتبقي') . ' ' . $money($d['outstanding']), 'url' => $reIndex],
        ['icon' => 'fa-vault', 'alert' => false, 'value' => $money($d['escrow_balance']), 'unit' => __('ر.س'), 'label' => __('رصيد حسابات الضمان'),
            'sub' => __('المتاح للسحب') . ' ' . $money($d['escrow_available']), 'url' => $reIndex],
    ];
    $devFollow = \App\Support\DashboardFollowUps::developer($d);
    // Inside a holding/contracting dashboard these lines join the owner's single follow-up list
    $mergedFollow = $mergedFollow ?? false;
@endphp

<div class="developer-overview mb-4">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <h2 class="h6 fw-bold mb-0"><i class="fas fa-city tone-text me-1"></i>{{ __('التطوير العقاري') }}</h2>
        <a href="{{ $reIndex }}" class="small">{{ __('كل المشاريع') }}</a>
    </div>

    <div class="row g-3 mb-3">
        @foreach($devKpis as $k)
            <div class="col-6 col-lg-3">
                <a href="{{ $k['url'] }}" class="card border-0 shadow-sm h-100 text-decoration-none owner-kpi">
                    <div class="card-body d-flex align-items-start gap-3">
                        <span class="owner-kpi-icon {{ $k['alert'] ? 'tone-alert' : 'tone-soft' }}"><i class="fas {{ $k['icon'] }}"></i></span>
                        <div class="min-w-0">
                            <div class="text-muted small">{{ $k['label'] }}</div>
                            <div class="fs-5 fw-bold text-body text-nowrap">{{ $k['value'] }} @isset($k['unit'])<small class="fs-6 fw-normal text-muted">{{ $k['unit'] }}</small>@endisset</div>
                            @if(!empty($k['sub']))<div class="small {{ $k['alert'] ? 'tone-text fw-bold' : 'tone-muted' }}">@if($k['alert'])<i class="fas fa-triangle-exclamation me-1"></i>@endif{{ $k['sub'] }}</div>@endif
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @if($d['awaiting_signature'])
        <p class="small mb-3">{{ __('قيمة الحجوزات') }} <bdi>{{ $money($d['reserved_value']) }}</bdi> {{ __('ر.س') }}
            · {{ __('المحصل من الحجوزات') }} <bdi>{{ $money($d['reserved_collected']) }}</bdi> {{ __('ر.س') }}</p>
    @endif
    <div class="row g-3">
        <div class="{{ $mergedFollow ? 'col-12' : 'col-xxl-8' }}">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span class="fw-bold"><i class="fas fa-bars-progress tone-text me-1"></i>{{ __('مشاريع التطوير') }}</span>
                    <span class="small text-muted">{{ __('نسبة التحصيل') }} {{ $collectPct }}% · {{ __('إيراد مثبت') }} {{ $money($d['revenue']) }} {{ __('ر.س') }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>{{ __('المشروع') }}</th>
                                <th>{{ __('الإنجاز') }}</th>
                                <th>{{ __('الوحدات المباعة') }}</th>
                                <th>{{ __('المبيعات') }}</th>
                                <th>{{ __('المحصل') }}</th>
                                @if($showGross)<th>{{ __('مجمل الربح المثبت') }}</th>@endif
                                <th>{{ __('حساب الضمان') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($d['projects'] as $r)
                                @php $p = $r['project']; $done = (float) $p->completion_percent; @endphp
                                <tr>
                                    <td class="min-w-0">
                                        <a href="{{ route('facility.accounting.real-estate.show', $p) }}" class="fw-semibold">{{ $p->code }}</a>
                                        <div class="small text-muted text-truncate" style="max-width:16rem">{{ $p->name }} · {{ \App\Models\ReProject::statusLabels()[$p->status] ?? $p->status }}</div>
                                    </td>
                                    <td style="min-width:8rem">
                                        <div class="progress tone-track" style="height:6px"><div class="progress-bar tone-bar" style="width: {{ min(100, $done) }}%"></div></div>
                                        <div class="small text-muted">{{ $done }}%@if($p->is_off_plan) · {{ __('معتمد') }} {{ (float) $p->certified_percent }}%@endif</div>
                                    </td>
                                    <td class="text-nowrap">{{ $r['sold'] }} / {{ $r['units'] }}<small class="d-block">{{ __('محجوزة') }} {{ $r['reserved'] }}</small></td>
                                    <td class="text-nowrap">{{ $money($r['sales_value']) }}</td>
                                    <td class="text-nowrap">{{ $money($r['collected']) }}</td>
                                    @if($showGross)
                                        <td class="text-nowrap">
                                            @if(\App\Support\FacilityAccess::canSeeProject(auth()->user(), $p->product_id))
                                                <a href="{{ route('facility.accounting.real-estate.show', $p) }}#development-profit"><bdi dir="ltr" class="{{ $r['booked']['profit'] < 0 ? 'text-danger' : 'font-semibold' }}">{{ $money($r['booked']['profit']) }}</bdi></a>
                                                @if($r['booked']['margin'] !== null)<small class="d-block"><bdi dir="ltr">{{ number_format($r['booked']['margin'], 1) }}%</bdi></small>@endif
                                                @if($r['difference'] > 0)<small class="d-block text-warning">{{ __('راجع التكلفة') }}</small>@endif
                                            @else — @endif
                                        </td>
                                    @endif
                                    <td class="text-nowrap small">
                                        @if($r['escrow'])
                                            {{ $money($r['escrow']['balance']) }}
                                            <div class="text-muted">{{ __('المتاح') }} {{ $money($r['escrow']['available']) }}</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @unless($mergedFollow)
        <div class="col-xxl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent fw-bold"><i class="fas fa-list-check tone-text me-1"></i>{{ __('يحتاج متابعة') }}</div>
                <div class="list-group list-group-flush">
                    @forelse($devFollow as $f)
                        <a href="{{ $f['url'] }}" class="list-group-item list-group-item-action d-flex align-items-start gap-2 small">
                            <i class="fas {{ $f['icon'] }} {{ $f['alert'] ? 'tone-text' : 'text-muted' }} mt-1"></i>
                            <span class="{{ $f['alert'] ? 'fw-semibold' : '' }}">{{ $f['text'] }}</span>
                        </a>
                    @empty
                        <div class="list-group-item small text-muted">{{ __('لا شيء متأخر في مبيعات الوحدات') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
        @endunless
    </div>
</div>

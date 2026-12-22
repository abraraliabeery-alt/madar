@extends('facility.layouts.app')

@section('title', __('اللوحة التنفيذية'))

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('اللوحة التنفيذية') }}</h1>
            <span class="text-muted small">{{ __('صورة شاملة لأداء المنشأة العقارية') }}</span>
        </div>
        <a href="{{ route('facility.reports.executive.pdf') }}" class="btn btn-sm btn-outline-danger">
            <i class="fas fa-file-pdf me-1"></i> {{ __('تصدير PDF') }}
        </a>
    </div>

    {{-- مؤشرات رئيسية --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-4 h-100">
                <div class="text-muted small mb-1">{{ __('نسبة الإشغال') }}</div>
                <div class="h2 fw-bold mb-1 {{ $occupancyRate >= 70 ? 'text-success' : ($occupancyRate >= 40 ? 'text-warning' : 'text-danger') }}">{{ $occupancyRate }}%</div>
                <div class="text-muted" style="font-size:.75rem">{{ $occupiedUnits }} {{ __('من') }} {{ $totalUnits }} {{ __('وحدة') }}</div>
                @if($reservedUnits ?? 0)<div class="text-muted" style="font-size:.75rem"><i class="fas fa-calendar-check"></i> {{ $reservedUnits }} {{ __('محجوزة بعقد لم يبدأ') }}</div>@endif
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-4 h-100">
                <div class="text-muted small mb-1">{{ __('نسبة التحصيل') }}</div>
                @if($collectionRate === null)
                <div class="h2 fw-bold mb-1">—</div>
                <div class="text-muted" style="font-size:.75rem">{{ __('لا فواتير مستحقة حتى اليوم') }}</div>
                @else
                <div class="h2 fw-bold mb-1 {{ $collectionRate >= 80 ? 'text-success' : ($collectionRate >= 50 ? 'text-warning' : 'text-danger') }}">{{ $collectionRate }}%</div>
                <div class="text-muted" style="font-size:.75rem">{{ __('من الفواتير المستحقة حتى اليوم') }} ({{ number_format($dueTotal, 0) }})</div>
                @endif
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-4 h-100">
                <div class="text-muted small mb-1">{{ __('إجمالي التحصيل') }}</div>
                <div class="h2 fw-bold mb-1 text-success">{{ number_format($totalCollected, 0) }}</div>
                <div class="text-muted" style="font-size:.75rem">{{ __('ر.س') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-4 h-100">
                <div class="text-muted small mb-1">{{ __('متأخرات') }}</div>
                <div class="h2 fw-bold mb-1 {{ $totalArrears > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($totalArrears, 0) }}</div>
                <div class="text-muted" style="font-size:.75rem">
                    <a href="{{ route('facility.reports.rentals.overdue') }}">{{ __('مركز المتأخرات') }}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        {{-- الإيراد الشهري --}}
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">{{ __('الإيراد — آخر 6 أشهر') }}</div>
                <div class="card-body">
                    <canvas id="revenueChart" height="110"></canvas>
                </div>
            </div>
        </div>

        {{-- أعلى العقارات --}}
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">{{ __('أعلى العقارات تحصيلا') }}</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <tbody>
                            @forelse($topProducts as $row)
                                @php $prod = $topProductNames->get($row->product_id); @endphp
                                <tr>
                                    <td class="ps-3">
                                        @if($prod)
                                            <a href="{{ route('facility.products.manage', $prod) }}">
                                                {{ $prod->getTranslatedTitle() ?? '#'.$row->product_id }}
                                            </a>
                                        @else #{{ $row->product_id }} @endif
                                    </td>
                                    <td class="text-end pe-3 fw-semibold text-success">{{ number_format($row->total, 0) }}</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-muted py-3">{{ __('لا بيانات') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        {{-- عقود تنتهي --}}
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">
                    {{ __('عقود تنتهي خلال 60 يوم (') }}{{ $expiringContracts->count() }})
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr><th class="ps-3">{{ __('العقد') }}</th><th>{{ __('العقار') }}</th><th>{{ __('المستأجر') }}</th><th>{{ __('ينتهي') }}</th><th class="pe-3">{{ __('المتبقي') }}</th></tr>
                        </thead>
                        <tbody>
                            @forelse($expiringContracts as $contract)
                                <tr>
                                    <td class="ps-3">
                                        <a href="{{ route('facility.contracts.show', $contract) }}">{{ $contract->contract_number ?? '#'.$contract->id }}</a>
                                    </td>
                                    <td class="small">{{ $contract->product?->getTranslatedTitle() ?? '—' }}</td>
                                    <td class="small">{{ $contract->tenant?->getTranslatedName() ?? $contract->user?->name ?? '—' }}</td>
                                    <td>{{ $contract->end_date?->format('Y-m-d') }}</td>
                                    <td class="pe-3"><span class="badge bg-warning text-dark">{{ (int) today()->diffInDays($contract->end_date->copy()->startOfDay()) }} {{ __('يوم') }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">{{ __('لا عقود تنتهي قريبا') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- تنبيهات تشغيلية --}}
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">{{ __('تنبيهات تشغيلية') }}</div>
                <div class="card-body">
                    @if($reservedUnits ?? 0)
                    <a href="{{ route('facility.products.timeline') }}" class="d-flex justify-content-between align-items-center mb-3 text-decoration-none text-dark">
                        <span><i class="fas fa-calendar-check me-2"></i>{{ __('محجوزة بعقد لم يبدأ') }}</span>
                        <span class="badge bg-light text-dark border">{{ $reservedUnits }}</span>
                    </a>
                    @endif
                    <a href="{{ route('facility.products.vacant') }}" class="d-flex justify-content-between align-items-center mb-3 text-decoration-none text-dark">
                        <span><i class="fas fa-door-open text-warning me-2"></i>{{ __('الوحدات الشاغرة') }}</span>
                        <span class="badge bg-warning text-dark">{{ count($vacantUnits ?? []) }}</span>
                    </a>
                    <a href="{{ route('facility.maintenance.index') }}" class="d-flex justify-content-between align-items-center mb-3 text-decoration-none text-dark">
                        <span><i class="fas fa-screwdriver-wrench text-info me-2"></i>{{ __('صيانة مفتوحة') }}</span>
                        <span class="badge bg-info">{{ $openMaintenance }}</span>
                    </a>
                    <a href="{{ route('facility.reports.rentals.overdue') }}" class="d-flex justify-content-between align-items-center text-decoration-none text-dark">
                        <span><i class="fas fa-clock text-danger me-2"></i>{{ __('متأخرات التحصيل') }}</span>
                        <span class="badge bg-danger">{{ number_format($totalArrears, 0) }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- رادار المخاطر --}}
    <div class="card shadow-sm border-danger mt-3">
        <div class="card-header bg-white fw-bold text-danger"><i class="fas fa-radar me-2"></i>{{ __('رادار المخاطر') }}</div>
        <div class="card-body">
            <div class="row g-3 text-center">
                <div class="col-md-4">
                    <div class="h4 fw-bold mb-1 {{ $vacantLong > 0 ? 'text-danger' : 'text-success' }}">{{ $vacantLong }}</div>
                    <div class="text-muted small">{{ __('وحدات شاغرة أكثر من 60 يوم') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="h4 fw-bold mb-1 {{ $agingMaintenance > 0 ? 'text-warning' : 'text-success' }}">{{ $agingMaintenance }}</div>
                    <div class="text-muted small">{{ __('طلبات صيانة مفتوحة +14 يوم') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="h4 fw-bold mb-1 {{ $criticalContracts > 0 ? 'text-danger' : 'text-success' }}">{{ $criticalContracts }}</div>
                    <div class="text-muted small">{{ __('عقود متأخرة +15 يوم (معرضة للتعثر)') }}</div>
                </div>
            </div>
        </div>
    </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: @json($months->pluck('label')),
        datasets: [{
            label: @js(__('الإيراد (ر.س)')),
            data: @json($months->pluck('revenue')),
            backgroundColor: getComputedStyle(document.documentElement).getPropertyValue('--brand-brown').trim(),
            borderRadius: 6,
        }]
    },
    options: {
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } }
    }
});
</script>
@endsection

@extends('facility.layouts.app')

@section('title', __('الميزانية العمومية'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 rounded-t-lg flex justify-between items-center">
            <h3 class="text-xl font-semibold text-gray-800">{{ __('الميزانية العمومية') }}</h3>
            <div class="flex space-x-2 rtl:space-x-reverse">
                <a href="{{ route('facility.accounting.reports.export-balance-sheet', request()->query()) }}" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                    <i class="fas fa-download"></i>
                    <span>{{ __('تصدير PDF') }}</span>
                </a>
                <a href="{{ route('facility.accounting.reports.index') }}" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                    <i class="fas fa-arrow-right"></i>
                    <span>{{ __('العودة للتقارير') }}</span>
                </a>
            </div>
        </div>

        <div class="p-6">
            <!-- معلومات التقرير -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div class="bg-white border border-gray-200 rounded-lg">
                    <div class="bg-gray-50 px-4 py-3 border-b border-gray-200 rounded-t-lg">
                        <h6 class="text-lg font-semibold text-gray-800 mb-0">{{ __('معلومات التقرير') }}</h6>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <strong class="text-gray-700">{{ __('الفترة:') }}</strong><br>
                                <span class="text-gray-600">{{ $period->name ?? __('جميع الفترات') }}</span>
                            </div>
                            <div>
                                <strong class="text-gray-700">{{ __('التاريخ:') }}</strong><br>
                                <span class="text-gray-600">{{ \Illuminate\Support\Carbon::parse($asOfDate)->format('Y-m-d') }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-white border border-gray-200 rounded-lg">
                    <div class="bg-gray-50 px-4 py-3 border-b border-gray-200 rounded-t-lg">
                        <h6 class="text-lg font-semibold text-gray-800 mb-0">{{ __('ملخص سريع') }}</h6>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <strong class="text-gray-700">{{ __('إجمالي الأصول:') }}</strong><br>
                                <span class="text-green-600 text-xl font-semibold">{{ $summary['total_assets'] ?? '0.00' }} {{ __('ر.س') }}</span>
                            </div>
                            <div>
                                <strong class="text-gray-700">{{ __('صافي القيمة:') }}</strong><br>
                                <span class="text-{{ ($summary['net_worth'] ?? 0) >= 0 ? 'green' : 'red' }}-600 text-xl font-semibold">
                                    {{ $summary['net_worth'] ?? '0.00' }} {{ __('ر.س') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

                    <!-- الميزانية العمومية -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">{{ __('الميزانية العمومية') }}</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead class="table-dark">
                                                <tr>
                                                    <th>{{ __('الأصول') }}</th>
                                                    <th class="text-end">{{ __('المبلغ') }}</th>
                                                    <th>{{ __('الخصوم وحقوق الملكية') }}</th>
                                                    <th class="text-end">{{ __('المبلغ') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <!-- الأصول -->
                                                <tr class="table-success">
                                                    <td><strong>{{ __('الأصول') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_assets'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                    <td><strong>{{ __('الخصوم') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_liabilities'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>

                                                <!-- الأصول المتداولة -->
                                                <tr class="table-light">
                                                    <td><strong>{{ __('الأصول المتداولة') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['current_assets'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                    <td><strong>{{ __('الخصوم المتداولة') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['current_liabilities'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                                @if(isset($currentAssets) && $currentAssets && count($currentAssets) > 0)
                                                    @foreach($currentAssets as $asset)
                                                        <tr>
                                                            <td style="padding-left: 2rem;">{{ $asset->account_name ?? __('غير محدد') }}</td>
                                                            <td class="text-end">{{ number_format($asset->balance ?? 0, 2) }} {{ __('ر.س') }}</td>
                                                            <td></td>
                                                            <td></td>
                                                        </tr>
                                                    @endforeach
                                                @endif

                                                <!-- الأصول الثابتة -->
                                                <tr class="table-light">
                                                    <td><strong>{{ __('الأصول الثابتة') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['fixed_assets'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                    <td><strong>{{ __('الخصوم طويلة الأجل') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['long_term_liabilities'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                                @if(isset($fixedAssets) && $fixedAssets && count($fixedAssets) > 0)
                                                    @foreach($fixedAssets as $asset)
                                                        <tr>
                                                            <td style="padding-left: 2rem;">{{ $asset->account_name ?? __('غير محدد') }}</td>
                                                            <td class="text-end">{{ number_format($asset->balance ?? 0, 2) }} {{ __('ر.س') }}</td>
                                                            <td></td>
                                                            <td></td>
                                                        </tr>
                                                    @endforeach
                                                @endif

                                                <!-- إجمالي الأصول -->
                                                <tr class="table-success">
                                                    <td><strong>{{ __('إجمالي الأصول') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_assets'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                    <td><strong>{{ __('إجمالي الخصوم') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_liabilities'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>

                                                <!-- حقوق الملكية -->
                                                <tr class="table-info">
                                                    <td></td>
                                                    <td></td>
                                                    <td><strong>{{ __('حقوق الملكية') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_equity'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                                @if(isset($equity) && $equity && count($equity) > 0)
                                                    @foreach($equity as $equityItem)
                                                        <tr>
                                                            <td></td>
                                                            <td></td>
                                                            <td style="padding-left: 2rem;">{{ $equityItem->account_name ?? __('غير محدد') }}</td>
                                                            <td class="text-end">{{ number_format($equityItem->balance ?? 0, 2) }} {{ __('ر.س') }}</td>
                                                        </tr>
                                                    @endforeach
                                                @endif

                                                <!-- إجمالي الخصوم وحقوق الملكية -->
                                                <tr class="table-info">
                                                    <td></td>
                                                    <td></td>
                                                    <td><strong>{{ __('إجمالي الخصوم وحقوق الملكية') }}</strong></td>
                                                    <td class="text-end"><strong>{{ $summary['total_liabilities_equity'] ?? '0.00' }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- تحليل إضافي -->
                    <div class="row mt-4">
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('تحليل الأصول') }}</h6>
                                </div>
                                <div class="card-body">
                                    @if(isset($assetAnalysis) && count($assetAnalysis) > 0)
                                        @foreach($assetAnalysis as $item)
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span>{{ $item['name'] }}</span>
                                                <div class="d-flex align-items-center">
                                                    <div class="progress me-2" style="width: 100px; height: 8px;">
                                                        <div class="progress-bar bg-success" style="width: {{ $item['percentage'] }}%"></div>
                                                    </div>
                                                    <small class="text-muted">{{ $item['percentage'] }}%</small>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <p class="text-muted">{{ __('لا توجد بيانات للتحليل') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('تحليل الخصوم') }}</h6>
                                </div>
                                <div class="card-body">
                                    @if(isset($liabilityAnalysis) && count($liabilityAnalysis) > 0)
                                        @foreach($liabilityAnalysis as $item)
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span>{{ $item['name'] }}</span>
                                                <div class="d-flex align-items-center">
                                                    <div class="progress me-2" style="width: 100px; height: 8px;">
                                                        <div class="progress-bar bg-warning" style="width: {{ $item['percentage'] }}%"></div>
                                                    </div>
                                                    <small class="text-muted">{{ $item['percentage'] }}%</small>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <p class="text-muted">{{ __('لا توجد بيانات للتحليل') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('مؤشرات مالية') }}</h6>
                                </div>
                                <div class="card-body">
                                    <div class="mb-2">
                                        <small class="text-muted">{{ __('نسبة السيولة:') }}</small>
                                        <div class="fw-bold">{{ $summary['liquidity_ratio'] ?? '0.00' }}</div>
                                    </div>
                                    <div class="mb-2">
                                        <small class="text-muted">{{ __('نسبة الدين:') }}</small>
                                        <div class="fw-bold">{{ $summary['debt_ratio'] ?? '0.00' }}</div>
                                    </div>
                                    <div class="mb-2">
                                        <small class="text-muted">{{ __('نسبة حقوق الملكية:') }}</small>
                                        <div class="fw-bold">{{ $summary['equity_ratio'] ?? '0.00' }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ملاحظات -->
                    <div class="row mt-4">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('ملاحظات') }}</h6>
                                </div>
                                <div class="card-body">
                                    <ul class="list-unstyled mb-0">
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('التقرير يعرض البيانات حتى التاريخ المحدد') }}</li>
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('جميع المبالغ بالريال السعودي') }}</li>
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('الأصول = الخصوم + حقوق الملكية') }}</li>
                                        @if(($summary['total_assets'] ?? 0) != ($summary['total_liabilities_equity'] ?? 0))
                                            <li><i class="fas fa-exclamation-triangle text-warning me-2"></i>{{ __('يوجد عدم توازن في الميزانية') }}</li>
                                        @endif
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.card {
    border: none;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-radius: 10px;
}

.card-header {
    background: rgba(var(--brand-brown-rgb),.06);
    border-bottom: 1px solid rgba(var(--brand-brown-rgb),.06);
    border-radius: 10px 10px 0 0 !important;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: var(--brand-fg);
    font-size: 0.875rem;
}

.table td {
    vertical-align: middle;
}

.table-bordered {
    border: 1px solid var(--brand-border);
}

.table-bordered th,
.table-bordered td {
    border: 1px solid var(--brand-border);
}

.table-dark th {
    background-color: var(--brand-fg);
    border-color: var(--brand-border);
}

.table-success {
    background-color: rgba(var(--brand-brown-rgb),.10);
}

.table-danger {
    background-color: rgba(var(--brand-brown-rgb),.10);
}

.table-info {
    background-color: rgba(var(--brand-brown-rgb),.10);
}

.table-light {
    background-color: rgba(var(--brand-brown-rgb),.06);
}

.btn {
    border-radius: 0.375rem;
    font-weight: 500;
}

.progress {
    background-color: rgba(var(--brand-brown-rgb),.06);
    border-radius: 0.375rem;
}

.progress-bar {
    border-radius: 0.375rem;
}

@media (max-width: 768px) {
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .card-body {
        padding: 1rem;
    }
}
</style>
@endpush

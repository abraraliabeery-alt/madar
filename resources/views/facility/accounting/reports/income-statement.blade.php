@extends('facility.layouts.app')

@section('title', __('قائمة الدخل'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 rounded-t-lg flex justify-between items-center">
            <h3 class="text-xl font-semibold text-gray-800">{{ __('قائمة الدخل') }}</h3>
            <div class="flex space-x-2 rtl:space-x-reverse">
                <a href="{{ route('facility.accounting.reports.export-income-statement', request()->query()) }}" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                    <i class="fas fa-download"></i>
                    <span>{{ __('تصدير PDF') }}</span>
                </a>
                <a href="{{ route('facility.accounting.reports.index') }}" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                    <i class="fas fa-arrow-right"></i>
                    <span>{{ __('العودة للتقارير') }}</span>
                </a>
            </div>
        </div>

                <div class="card-body">
                    <!-- معلومات التقرير -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('معلومات التقرير') }}</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-6">
                                            <strong>{{ __('الفترة:') }}</strong><br>
                                            <span class="text-muted">{{ $period?->display_name ?? __('جميع الفترات') }}</span>
                                        </div>
                                        <div class="col-6">
                                            <strong>{{ __('التاريخ:') }}</strong><br>
                                            <span class="text-muted">{{ $startDate->format('Y-m-d') }} - {{ $endDate->format('Y-m-d') }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('ملخص سريع') }}</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-6">
                                            <strong>{{ __('إجمالي الإيرادات:') }}</strong><br>
                                            <span class="text-success h5">{{ number_format((float) ($summary['total_revenue'] ?? 0), 2) }} {{ __('ر.س') }}</span>
                                        </div>
                                        <div class="col-6">
                                            <strong>{{ __('صافي الربح:') }}</strong><br>
                                            <span class="text-{{ ($summary['net_profit'] ?? 0) >= 0 ? 'success' : 'danger' }} h5">
                                                {{ number_format((float) ($summary['net_profit'] ?? 0), 2) }} {{ __('ر.س') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- قائمة الدخل -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">{{ __('قائمة الدخل') }}</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead class="table-dark">
                                                <tr>
                                                    <th>{{ __('الوصف') }}</th>
                                                    <th class="text-end">{{ __('المبلغ') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <!-- الإيرادات -->
                                                <tr class="table-success">
                                                    <td><strong>{{ __('الإيرادات') }}</strong></td>
                                                    <td class="text-end"><strong>{{ number_format((float) ($summary['total_revenue'] ?? 0), 2) }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                                @if(isset($revenues) && $revenues->count() > 0)
                                                    @foreach($revenues as $revenue)
                                                        <tr>
                                                            <td style="padding-left: 2rem;">{{ $revenue->account_name }}</td>
                                                            <td class="text-end">{{ number_format($revenue->total_amount, 2) }} {{ __('ر.س') }}</td>
                                                        </tr>
                                                    @endforeach
                                                @endif

                                                <!-- إجمالي الإيرادات -->
                                                <tr class="table-success">
                                                    <td><strong>{{ __('إجمالي الإيرادات') }}</strong></td>
                                                    <td class="text-end"><strong>{{ number_format((float) ($summary['total_revenue'] ?? 0), 2) }} {{ __('ر.س') }}</strong></td>
                                                </tr>

                                                <!-- المصروفات -->
                                                <tr class="table-danger">
                                                    <td><strong>{{ __('المصروفات') }}</strong></td>
                                                    <td class="text-end"><strong>{{ number_format((float) ($summary['total_expenses'] ?? 0), 2) }} {{ __('ر.س') }}</strong></td>
                                                </tr>
                                                @if(isset($expensesList) && $expensesList->count() > 0)
                                                    @foreach($expensesList as $expense)
                                                        <tr>
                                                            <td style="padding-left: 2rem;">{{ $expense->account_name }}</td>
                                                            <td class="text-end">{{ number_format($expense->total_amount, 2) }} {{ __('ر.س') }}</td>
                                                        </tr>
                                                    @endforeach
                                                @endif

                                                <!-- إجمالي المصروفات -->
                                                <tr class="table-danger">
                                                    <td><strong>{{ __('إجمالي المصروفات') }}</strong></td>
                                                    <td class="text-end"><strong>{{ number_format((float) ($summary['total_expenses'] ?? 0), 2) }} {{ __('ر.س') }}</strong></td>
                                                </tr>

                                                <!-- صافي الربح -->
                                                <tr class="table-{{ ($summary['net_profit'] ?? 0) >= 0 ? 'success' : 'danger' }}">
                                                    <td><strong>{{ __('صافي الربح') }}</strong></td>
                                                    <td class="text-end"><strong>{{ number_format((float) ($summary['net_profit'] ?? 0), 2) }} {{ __('ر.س') }}</strong></td>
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
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('تحليل الإيرادات') }}</h6>
                                </div>
                                <div class="card-body">
                                    @php
                                        if (empty($revenueAnalysis) && isset($revenues) && $revenues->sum('total_amount') > 0) {
                                            $__sum = (float) $revenues->sum('total_amount');
                                            $revenueAnalysis = $revenues->sortByDesc('total_amount')->map(fn ($r) => ['name' => $r->account_name, 'percentage' => round((float) $r->total_amount / $__sum * 100, 1)])->values()->all();
                                        }
                                    @endphp
                                    @if(isset($revenueAnalysis) && count($revenueAnalysis) > 0)
                                        @foreach($revenueAnalysis as $item)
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
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="card-title mb-0">{{ __('تحليل المصروفات') }}</h6>
                                </div>
                                <div class="card-body">
                                    @php
                                        if (empty($expenseAnalysis) && isset($expensesList) && $expensesList->sum('total_amount') > 0) {
                                            $__sum = (float) $expensesList->sum('total_amount');
                                            $expenseAnalysis = $expensesList->sortByDesc('total_amount')->map(fn ($r) => ['name' => $r->account_name, 'percentage' => round((float) $r->total_amount / $__sum * 100, 1)])->values()->all();
                                        }
                                    @endphp
                                    @if(isset($expenseAnalysis) && count($expenseAnalysis) > 0)
                                        @foreach($expenseAnalysis as $item)
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span>{{ $item['name'] }}</span>
                                                <div class="d-flex align-items-center">
                                                    <div class="progress me-2" style="width: 100px; height: 8px;">
                                                        <div class="progress-bar bg-danger" style="width: {{ $item['percentage'] }}%"></div>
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
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('التقرير يعرض البيانات للفترة المحددة') }}</li>
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('جميع المبالغ بالريال السعودي') }}</li>
                                        <li><i class="fas fa-info-circle text-info me-2"></i>{{ __('صافي الربح = إجمالي الإيرادات - إجمالي المصروفات') }}</li>
                                        @if(($summary['net_profit'] ?? 0) < 0)
                                            <li><i class="fas fa-exclamation-triangle text-warning me-2"></i>{{ __('يوجد خسارة في هذه الفترة') }}</li>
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

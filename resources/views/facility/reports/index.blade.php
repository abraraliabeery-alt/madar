@extends('facility.layouts.app')

@section('title', __('facility.reports.title'))

@section('content')
<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h4 fw-bold mb-1">{{ __('facility.reports.title') }}</h1>
        <p class="text-muted small mb-0">{{ __('اختر نوع التقرير') }}</p>
    </div>

    <div class="row g-3">
        @if($isContracting ?? false)
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.projects.report') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-primary fs-4"><i class="fas fa-helmet-safety"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('تقرير أداء المشاريع') }}</div>
                            <div class="text-muted small">{{ __('الإنجاز والتكلفة لكل مشروع') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.procurement.index') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-success fs-4"><i class="fas fa-cart-shopping"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('المشتريات') }}</div>
                            <div class="text-muted small">{{ __('أوامر الشراء وتكلفة المواد') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.hr.attendance') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-info fs-4"><i class="fas fa-user-clock"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('الحضور والعمالة') }}</div>
                            <div class="text-muted small">{{ __('أيام العمل وتكلفة العمالة لكل مشروع') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.accounting.reports.index') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-danger fs-4"><i class="fas fa-scale-balanced"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('التقارير المحاسبية') }}</div>
                            <div class="text-muted small">{{ __('الميزانية، التدفق النقدي، الأرباح والخسائر') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        @endif
        @if($isRealEstate ?? true)
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.reports.bookings') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-primary fs-4"><i class="fas fa-calendar-check"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('facility.sidebar.reports_bookings') }}</div>
                            <div class="text-muted small">{{ __('حالة وأداء الحجوزات') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.reports.products') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-success fs-4"><i class="fas fa-box"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('facility.sidebar.reports_products') }}</div>
                            <div class="text-muted small">{{ __('المنتجات وعدد الحجوزات') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.reports.rentals.occupancy') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-info fs-4"><i class="fas fa-bed"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('facility.sidebar.reports_occupancy') }}</div>
                            <div class="text-muted small">{{ __('إشغال الوحدات') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.reports.rentals.collections') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-danger fs-4"><i class="fas fa-money-check-dollar"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('facility.sidebar.reports_collections') }}</div>
                            <div class="text-muted small">{{ __('تحصيل الإيجارات') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        @endif
        <div class="col-12 col-md-6 col-xl-3">
            <a href="{{ route('facility.reports.revenue') }}" class="text-decoration-none">
                <div class="card shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="text-warning fs-4"><i class="fas fa-coins"></i></div>
                        <div>
                            <div class="fw-bold">{{ __('facility.sidebar.reports_revenue') }}</div>
                            <div class="text-muted small">{{ __('الإيرادات الشهرية') }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>
@endsection

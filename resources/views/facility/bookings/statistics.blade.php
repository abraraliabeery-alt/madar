@extends('facility.layouts.app')

@section('title', __('إحصائيات المعاينات'))

@section('content')
<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h4 fw-bold mb-1">{{ __('إحصائيات المعاينات') }}</h1>
        <a href="{{ route('facility.bookings.index') }}" class="text-muted small">{{ __('← العودة للمعاينات') }}</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm h-100 border-start border-4 border-primary"><div class="card-body">
                <div class="text-muted small">{{ __('إجمالي المعاينات') }}</div>
                <div class="h4 fw-bold mb-0">{{ $stats['total_bookings'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm h-100 border-start border-4 border-success"><div class="card-body">
                <div class="text-muted small">{{ __('مؤكدة') }}</div>
                <div class="h4 fw-bold mb-0">{{ $stats['confirmed_bookings'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm h-100 border-start border-4 border-info"><div class="card-body">
                <div class="text-muted small">{{ __('مدفوعة') }}</div>
                <div class="h4 fw-bold mb-0">{{ $stats['paid_bookings'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm h-100 border-start border-4 border-warning"><div class="card-body">
                <div class="text-muted small">{{ __('إيراد الشهر') }}</div>
                <div class="h4 fw-bold mb-0">{{ number_format((float) $stats['monthly_revenue'], 2) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-bold">{{ __('أحدث المعاينات') }}</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>{{ __('العميل') }}</th>
                        <th>{{ __('المنتج') }}</th>
                        <th>{{ __('المبلغ') }}</th>
                        <th>{{ __('التاريخ') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($stats['recent_bookings'] as $booking)
                        <tr>
                            <td>{{ $booking->id }}</td>
                            <td>{{ $booking->user->name ?? $booking->name ?? '—' }}</td>
                            <td>{{ $booking->product?->getTranslatedTitle() ?: '—' }}</td>
                            <td>{{ number_format((float) $booking->total_amount, 2) }}</td>
                            <td>{{ $booking->created_at?->format('Y-m-d') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ __('لا توجد حجوزات') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', __('facility.dashboard.title'))
@section('content')
<div class="container py-4">
    <h1 class="mb-4">{{ __('لوحة المنشأة') }}</h1>

    <div class="row g-3">
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted">{{ __('إجمالي الإعلانات') }}</div>
                    <div class="fs-3 fw-bold">{{ number_format($totalProducts) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted">{{ __('المميزة') }}</div>
                    <div class="fs-3 fw-bold">{{ number_format($featuredProducts) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted">{{ __('الموثقة') }}</div>
                    <div class="fs-3 fw-bold">{{ number_format($verifiedProducts) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted">{{ __('عدد المنشآت') }}</div>
                    <div class="fs-3 fw-bold">{{ number_format($totalFacilities) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header">{{ __('أفضل الإعلانات') }}</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('العنوان') }}</th>
                            <th>{{ __('المنشأة') }}</th>
                            <th>{{ __('المشاهدات') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($topProducts as $p)
                            <tr>
                                <td>{{ $p->id }}</td>
                                <td>{{ $p->address }}</td>
                                <td>{{ optional($p->facility)->name }}</td>
                                <td>{{ number_format($p->views_count ?? 0) }}</td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('public.products.show', $p->id) }}" target="_blank">{{ __('عرض') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4">{{ __('لا توجد بيانات') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

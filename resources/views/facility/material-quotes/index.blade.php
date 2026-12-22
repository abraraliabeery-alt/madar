@extends('facility.layouts.app')

@section('title', __('طلبات أسعار منتجاتي'))

@section('content')
<div class="container-fluid">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('طلبات أسعار منتجاتي') }}</h1>
            <p class="text-muted small mb-0">{{ __('طلبات العملاء من صفحة مواد البناء. المنصة تتواصل مع العميل وتوصل لك الطلب، فبيانات تواصله ما تظهر هنا.') }}</p>
        </div>
        <a href="{{ route('facility.products.create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i> {{ __('إضافة منتج') }}</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-3 mb-4">
        @foreach($statuses as $key => $label)
            <div class="col-6 col-md-4">
                <a href="{{ route('facility.material-quotes.index', ['status' => $key]) }}" class="card shadow-sm border-0 h-100 text-decoration-none">
                    <div class="card-body text-center">
                        <div class="text-muted small mb-1">{{ $label }}</div>
                        <div class="h4 mb-0">{{ $stats[$key] ?? 0 }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>{{ __('المنتج') }}</th>
                        <th>{{ __('الكمية') }}</th>
                        <th>{{ __('المدينة') }}</th>
                        <th>{{ __('ملاحظات العميل') }}</th>
                        <th>{{ __('الحالة') }}</th>
                        <th>{{ __('التاريخ') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotes as $quote)
                        <tr>
                            <td>{{ $quote->id }}</td>
                            <td>
                                @if($quote->product)
                                    <a href="{{ route('facility.products.edit', $quote->product) }}">{{ $quote->product->getTranslatedTitle() }}</a>
                                @else — @endif
                            </td>
                            <td>{{ rtrim(rtrim(number_format((float) $quote->quantity, 2), '0'), '.') }} {{ \App\Services\MaterialCatalog::unitLabel($quote->product?->price_unit) }}</td>
                            <td>{{ $quote->city ?: '—' }}</td>
                            <td><small>{{ $quote->notes ?: '—' }}</small></td>
                            <td>
                                <form method="POST" action="{{ route('facility.material-quotes.status', $quote) }}">
                                    @csrf
                                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        @foreach($statuses as $key => $label)
                                            <option value="{{ $key }}" @selected($quote->status === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </td>
                            <td><small>{{ $quote->created_at?->format('Y-m-d H:i') }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">{{ __('ما وصلتك طلبات بعد. أضف منتجاتك في تصنيف مواد البناء لتظهر للعملاء.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $quotes->links() }}</div>
</div>
@endsection

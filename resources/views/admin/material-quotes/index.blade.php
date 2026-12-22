@extends('admin.layouts.app')

@section('panel_title', 'طلبات عروض أسعار المواد')

@section('content')
@php $statusColors = ['new' => 'bg-info', 'quoted' => 'bg-success', 'closed' => 'bg-secondary']; @endphp
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-0 fw-bold">طلبات عروض أسعار المواد</h5>
            <small class="text-muted">طلبات العملاء على منتجات المصانع والموردين. بيانات العميل تظهر هنا فقط، والمنشأة تشوف الطلب بدونها.</small>
        </div>
        <a href="{{ route('public.materials.index') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-external-link-alt"></i> صفحة مواد البناء
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-3 mb-4">
        @foreach($statuses as $key => $label)
            <div class="col-6 col-md-4">
                <a href="{{ route('admin.material-quotes.index', ['status' => $key]) }}" class="card shadow-sm border-0 h-100 text-decoration-none">
                    <div class="card-body text-center">
                        <h6 class="text-muted mb-2">{{ $label }}</h6>
                        <h3 class="mb-0">{{ $stats[$key] ?? 0 }}</h3>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2">
                <div class="col-md-6">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="بحث: اسم العميل، الجوال، المدينة، المنشأة">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">كل الحالات</option>
                        @foreach($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3"><button class="btn btn-primary w-100">فلتر</button></div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>المنتج</th>
                        <th>المنشأة</th>
                        <th>العميل</th>
                        <th>الكمية</th>
                        <th>المدينة</th>
                        <th>ملاحظات</th>
                        <th>الحالة</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotes as $quote)
                        <tr>
                            <td>{{ $quote->id }}</td>
                            <td>
                                @if($quote->product)
                                    <a href="{{ route('public.products.show', $quote->product) }}" target="_blank" rel="noopener">{{ $quote->product->getTranslatedTitle() }}</a>
                                @else — @endif
                            </td>
                            <td>{{ $quote->facility?->name ?? '—' }}</td>
                            <td>
                                <div>{{ $quote->name }}</div>
                                <small class="text-muted" dir="ltr">{{ $quote->phone }}</small>
                            </td>
                            <td>{{ rtrim(rtrim(number_format((float) $quote->quantity, 2), '0'), '.') }} {{ \App\Services\MaterialCatalog::unitLabel($quote->product?->price_unit) }}</td>
                            <td>{{ $quote->city ?: '—' }}</td>
                            <td><small>{{ \Illuminate\Support\Str::limit($quote->notes, 80) ?: '—' }}</small></td>
                            <td>
                                <form method="POST" action="{{ route('admin.material-quotes.status', $quote) }}" class="d-flex gap-1">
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
                        <tr><td colspan="9" class="text-center text-muted py-5">لا توجد طلبات بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $quotes->links() }}</div>
</div>
@endsection

@extends('admin.layouts.app')

@section('panel_title', 'مشاريع الملاك')

@section('content')
<?php
$statusColors = ['new' => 'bg-info', 'contacted' => 'bg-warning text-dark', 'published' => 'bg-success', 'rejected' => 'bg-secondary'];
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-0 fw-bold">مشاريع الملاك</h5>
            <small class="text-muted">مشاريع أرسلها الملاك من صفحة "اطرح مشروعك". راجعها ثم انشرها في سوق المنافسات.</small>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('public.project-submissions.form'))
            <a href="{{ route('public.project-submissions.form') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-external-link-alt"></i> صفحة النموذج العامة
            </a>
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-3 mb-4">
        @foreach($statuses as $key => $label)
            <div class="col-6 col-md-3">
                <a href="{{ route('admin.project-submissions.index', ['status' => $key]) }}" class="card shadow-sm border-0 h-100 text-decoration-none">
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
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="بحث: العنوان، الاسم، الجوال، المدينة">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">كل الحالات</option>
                        @foreach($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary w-100">فلتر</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>المشروع</th>
                        <th>المالك</th>
                        <th>المدينة</th>
                        <th>الميزانية</th>
                        <th>الحالة</th>
                        <th>التاريخ</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($submissions as $submission)
                        <tr>
                            <td>{{ $submission->id }}</td>
                            <td>
                                <div class="fw-semibold">{{ $submission->title }}</div>
                                <small class="text-muted">{{ $submission->project_type_label }}</small>
                            </td>
                            <td>
                                <div>{{ $submission->name }}</div>
                                <small class="text-muted" dir="ltr">{{ $submission->phone }}</small>
                            </td>
                            <td>{{ $submission->city ?: '—' }}</td>
                            <td>{{ $submission->budget ? number_format((float) $submission->budget) . ' ر.س' : '—' }}</td>
                            <td><span class="badge {{ $statusColors[$submission->status] ?? 'bg-light text-dark' }}">{{ $statuses[$submission->status] ?? $submission->status }}</span></td>
                            <td><small>{{ $submission->created_at?->format('Y-m-d H:i') }}</small></td>
                            <td><a href="{{ route('admin.project-submissions.show', $submission) }}" class="btn btn-sm btn-outline-primary">مراجعة</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-5">لا توجد مشاريع بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $submissions->links() }}</div>
</div>
@endsection

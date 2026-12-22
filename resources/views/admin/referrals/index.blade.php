@extends('admin.layouts.app')

@section('panel_title', 'الإحالات')

@section('content')
<div class="container-fluid">
    <div class="mb-3">
        <h5 class="mb-0 fw-bold">الإحالات</h5>
        <small class="text-muted">الحسابات اللي انسوت من رابط إحالة: مين جاب مين ومتى.</small>
    </div>

    @if($topReferrers->isNotEmpty())
        <div class="row g-3 mb-4">
            @foreach($topReferrers as $top)
                <div class="col-6 col-md">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body text-center">
                            <div class="text-muted small mb-1">{{ $top->referrer?->name ?? '—' }}</div>
                            <div class="h4 mb-0">{{ $top->total }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2">
                <div class="col-md-9">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="بحث: اسم أو جوال المحيل أو المسجل">
                </div>
                <div class="col-md-3"><button class="btn btn-primary w-100">بحث</button></div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>المحيل</th>
                        <th>المسجل</th>
                        <th>تاريخ التسجيل</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($referrals as $referral)
                        <tr>
                            <td>{{ $referral->id }}</td>
                            <td>
                                <div>{{ $referral->referrer?->name ?? '—' }}</div>
                                <small class="text-muted" dir="ltr">{{ $referral->referrer?->phone_number }}</small>
                            </td>
                            <td>
                                <div>{{ $referral->referredUser?->name ?? '—' }}</div>
                                <small class="text-muted" dir="ltr">{{ $referral->referredUser?->phone_number }}</small>
                            </td>
                            <td><small>{{ ($referral->converted_at ?? $referral->created_at)?->format('Y-m-d H:i') }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">ما فيه إحالات بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $referrals->links() }}</div>
</div>
@endsection

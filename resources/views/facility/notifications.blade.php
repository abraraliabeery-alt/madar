@extends('facility.layouts.app')

@section('title', __('facility.sidebar.notifications'))

@section('content')
<div class="container-fluid">
    <div class="mb-3 d-flex align-items-center justify-content-between">
        <h1 class="h4 fw-bold mb-0">{{ __('facility.sidebar.notifications') }}</h1>
        <form method="POST" action="{{ route('facility.notifications.mark-read') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('تعليم الكل كمقروء') }}</button>
        </form>
    </div>

    <div class="mb-3">
        <button type="button" class="btn btn-outline-primary btn-sm" id="employee-device-toggle" disabled
                data-key="{{ app(\App\Services\EmployeeWebPush::class)->publicKey() }}"
                data-owner="{{ auth()->id() }}" data-url="{{ route('facility.notifications.device') }}"
                data-worker="{{ asset('employee-notifications-sw.js') }}">{{ __('تفعيل إشعارات هذا الجهاز') }}</button>
        <span id="employee-device-status" class="small text-muted" role="status"></span>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="employee-urgent-sound" aria-pressed="false" hidden>{{ __('تشغيل صوت التنبيه العاجل') }}</button>
    </div>
    <div class="card shadow-sm">
        <div class="list-group list-group-flush">
            @forelse($notifications as $notification)
                <div class="list-group-item {{ $notification->unread() ? 'bg-light' : '' }}">
                    <div class="d-flex justify-content-between">
                        <div class="small text-muted">{{ $notification->created_at?->diffForHumans() ?? '' }}</div>
                        @if(data_get($notification->data, 'urgent'))
                            <span class="badge bg-danger">{{ __('عاجل') }}</span>
                        @else
                            @php($nKind = ['procurement.po_sent' => 'أمر شراء', 'approval.request' => 'طلب اعتماد', 'BookingCreated' => 'حجز جديد', 'BookingStatusChanged' => 'تحديث حجز', 'NewProductAdded' => 'إضافة جديدة'][class_basename($notification->type)] ?? null)
                            @if($nKind)<span class="badge bg-secondary">{{ __($nKind) }}</span>@endif
                        @endif
                    </div>
                    @php($nUrl = data_get($notification->data ?? [], 'action_url') ?: data_get($notification->data ?? [], 'url'))
                    <div>@if($nUrl)<a href="{{ $nUrl }}">@endif{{ data_get($notification->data ?? [], 'message', data_get($notification->data ?? [], 'reference', __('إشعار جديد'))) }}@if($nUrl)</a>@endif</div>
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-4">
                    <i class="fas fa-bell-slash fs-4 d-block mb-2"></i>
                    {{ __('لا توجد إشعارات حاليا') }}
                </div>
            @endforelse
        </div>
        @if($notifications instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="card-footer">{{ $notifications->links() }}</div>
        @endif
    </div>
</div>
@endsection

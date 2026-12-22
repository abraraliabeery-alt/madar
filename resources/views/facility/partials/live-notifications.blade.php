@if(auth()->check() && request()->routeIs('facility.*'))
    <div id="employee-live-alert" role="status" aria-live="polite" hidden
         style="position:fixed;inset-inline-end:1rem;bottom:1rem;z-index:1085;max-width:min(24rem,92vw)"
         class="card shadow p-3" data-feed="{{ route('facility.notifications.feed') }}"
         data-owner="{{ auth()->id() }}" data-inbox="{{ route('facility.notifications') }}"
         data-device-url="{{ route('facility.notifications.device.remove') }}"
         data-initial="{{ auth()->user()->unreadNotifications()->reorder()->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('id')->toJson() }}">
        <a data-alert-link href="{{ route('facility.notifications') }}"></a>
        <button type="button" class="btn btn-sm btn-link" data-dismiss-alert>{{ __('إغلاق') }}</button>
    </div>
    <script defer src="{{ asset('js/employee-notifications.js') }}"></script>
@endif

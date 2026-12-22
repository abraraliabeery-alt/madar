@extends('facility.layouts.app')

@section('title', __('زياراتي'))

@section('content')
@php
    $statusLabel = ['planned' => __('مجدولة'), 'checked_in' => __('في الموقع'), 'completed' => __('مكتملة'), 'cancelled' => __('ملغاة')];
@endphp
<div class="field-screen container mx-auto px-4 py-6 max-w-2xl">
    <h1 class="text-xl font-semibold text-gray-800 mb-1">{{ __('زياراتي') }}</h1>
    <p class="text-sm text-gray-500 mb-5">{{ __('سجل حضورك عند وصولك الموقع.') }}</p>

    @if(session('success'))
        <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif

    @forelse($visits as $v)
        <div class="bg-white rounded-lg shadow-sm p-4 mb-3" data-visit-draft="{{ auth()->id() }}:{{ $v->facility_id }}:{{ $v->id }}">
            <div class="flex items-center justify-between mb-2">
                <p class="font-medium text-gray-800">{{ $v->product?->translations->forLocale()->title ?? __('زيارة عامة') }}</p>
                <span class="text-xs px-2 py-0.5 rounded-full {{ $v->status === 'completed' ? 'bg-green-100 text-green-700' : ($v->status === 'checked_in' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500') }}">
                    {{ $statusLabel[$v->status] ?? $v->status }}
                </span>
            </div>
            <p class="text-xs text-gray-500 mb-3"><i class="far fa-clock ml-1"></i>{{ optional($v->planned_at)->format('Y-m-d H:i') }}@if($v->notes) — {{ $v->notes }}@endif</p>

            @if($v->status === 'planned')
                <form method="POST" action="{{ route('facility.visits.check-in', $v) }}" class="geo-form">
                    @csrf
                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                    <button type="submit" class="w-full py-3 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700">
                        <i class="fas fa-map-marker-alt ml-1"></i>{{ __('تسجيل الحضور (بموقعي)') }}
                    </button>
                </form>
            @elseif($v->status === 'checked_in')
                <form method="POST" action="{{ route('facility.visits.check-out', $v) }}" class="geo-form space-y-2">
                    @csrf
                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                    <label for="report-{{ $v->id }}" class="block text-sm">{{ __('تقرير الزيارة') }}</label>
                    <textarea id="report-{{ $v->id }}" maxlength="2000" name="report" rows="2" placeholder="{{ __('تقرير الزيارة...') }}" class="w-full rounded-lg border-gray-300 text-sm"></textarea>
                    <button type="submit" class="w-full py-3 rounded-lg bg-green-600 text-white text-sm font-semibold hover:bg-green-700">
                        <i class="fas fa-sign-out-alt ml-1"></i>{{ __('إنهاء الزيارة') }}
                    </button>
                </form>
            @elseif($v->status === 'completed' && filled($v->report))
                <p class="text-sm whitespace-pre-line break-words"><strong>{{ __('تقرير الزيارة') }}</strong><br>{{ $v->report }}</p>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-lg shadow-sm p-10 text-center text-sm text-gray-400">{{ __('لا زيارات مسندة لك.') }}</div>
    @endforelse

    {{ $visits->links() }}
</div>

<script>
document.querySelectorAll('[data-visit-draft]').forEach(function (card) {
    var key = 'facility:visit-report:' + card.dataset.visitDraft;
    var report = card.querySelector('textarea[name=report]');
    try {
        if (!report) {
            sessionStorage.removeItem(key);
            return;
        }
        report.value = sessionStorage.getItem(key) ?? report.value;
        report.addEventListener('input', function () {
            try { sessionStorage.setItem(key, report.value); } catch (_) {}
        });
    } catch (_) {}
});
document.querySelectorAll('form.geo-form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        e.preventDefault();
        if (f.dataset.pending) { return; }
        f.dataset.pending = '1';
        var button = f.querySelector('button[type=submit]');
        button.dataset.original = button.innerHTML;
        button.disabled = true;
        button.textContent = @js(__('جار التسجيل…'));
        var submitted = false;
        var done = function () {
            if (submitted) { return; }
            submitted = true;
            f.submit();
        };
        if (!navigator.geolocation) { done(); return; }
        var timer = setTimeout(done, 5000);
        navigator.geolocation.getCurrentPosition(function (pos) {
            clearTimeout(timer);
            f.querySelector('input[name=lat]').value = pos.coords.latitude;
            f.querySelector('input[name=lng]').value = pos.coords.longitude;
            done();
        }, function () { clearTimeout(timer); done(); }, { timeout: 5000 });
    });
});
window.addEventListener('pageshow', function (event) {
    if (event.persisted) { document.querySelectorAll('form.geo-form[data-pending]').forEach(function (form) {
        delete form.dataset.pending;
        var button = form.querySelector('button[type=submit]');
        button.disabled = false;
        button.innerHTML = button.dataset.original;
    }); }
});
</script>
@endsection

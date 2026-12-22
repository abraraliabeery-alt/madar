@extends('facility.layouts.app')

@section('title', __('الزيارات والمناديب'))

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
@endpush

@section('content')
@php
    $statusLabel = ['planned' => __('مجدولة'), 'checked_in' => __('في الموقع'), 'completed' => __('مكتملة'), 'cancelled' => __('ملغاة')];
    $statusClass = ['planned' => 'bg-gray-100 text-gray-600', 'checked_in' => 'bg-blue-100 text-blue-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-red-100 text-red-600'];
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-gray-800 mb-1">{{ __('الزيارات والمناديب') }}</h1>
            <p class="text-sm text-gray-500">{{ __('جدولة زيارات المواقع وتتبع حضور المناديب.') }}</p>
        </div>
        <button onclick="document.getElementById('planForm').classList.toggle('hidden')" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 shadow-sm">
            <i class="fas fa-plus"></i>{{ __('جدولة زيارة') }}
        </button>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif

    <div id="planForm" class="hidden mb-6 bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-700">{{ __('زيارة جديدة') }}</h3>
            <button type="button" onclick="document.getElementById('planForm').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-sm"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('facility.visits.store') }}" class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('المشروع') }} <span class="text-gray-400">{{ __('(اختياري)') }}</span></label>
                <select name="product_id" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">{{ __('بدون مشروع') }}</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}">{{ $p->translations->forLocale()->title ?? __('مشروع #').$p->id }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('المندوب') }} <span class="text-red-500">*</span></label>
                <select name="user_id" required class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">{{ __('اختر المندوب...') }}</option>
                    @foreach($reps as $u)
                        <option value="{{ $u->id }}">{{ $u->name ?? __('مستخدم #').$u->id }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('موعد الزيارة') }} <span class="text-red-500">*</span></label>
                <input type="datetime-local" name="planned_at" required class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('ملاحظات') }}</label>
                <input type="text" name="notes" placeholder="{{ __('تفاصيل إضافية للمندوب...') }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">
                    <i class="fas fa-calendar-check"></i>{{ __('جدولة') }}
                </button>
            </div>
        </form>
    </div>

    @php
        $mapped = $visits->filter(fn($v) => $v->check_in_lat && $v->check_in_lng)->values();
        $mapData = $mapped->map(function($v) use ($statusLabel) {
            return [
                'lat' => (float) $v->check_in_lat,
                'lng' => (float) $v->check_in_lng,
                'user' => $v->user?->name,
                'time' => optional($v->check_in_at)->format('Y-m-d H:i'),
                'status' => $statusLabel[$v->status] ?? $v->status,
            ];
        })->values();
    @endphp
    @if($mapped->isNotEmpty())
        <div class="mb-6 bg-white rounded-lg shadow-sm p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3"><i class="fas fa-map-marked-alt ml-1"></i>{{ __('مواقع الحضور على الخريطة') }}</h2>
            <div id="visitsMap" class="w-full h-72 rounded-lg z-0"></div>
        </div>
    @endif

    @if($activeNow->isNotEmpty())
        <div class="mb-6 bg-blue-50 border border-blue-200 rounded-lg p-4">
            <h2 class="text-sm font-semibold text-blue-800 mb-3"><i class="fas fa-map-marker-alt ml-1"></i>{{ __('في الموقع الآن (') }}{{ $activeNow->count() }})</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                @foreach($activeNow as $v)
                    <div class="bg-white rounded-lg p-3 flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-800">{{ $v->user?->name }}</p>
                            <p class="text-xs text-gray-500">{{ $v->product?->translations->forLocale()->title ?? __('زيارة عامة') }} {{ __('· دخل') }} {{ $v->check_in_at->format('H:i') }}</p>
                        </div>
                        <span class="w-2.5 h-2.5 rounded-full bg-blue-500 animate-pulse"></span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if($today->isNotEmpty())
        <div class="mb-6 bg-white rounded-lg shadow-sm p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">{{ __('زيارات اليوم') }}</h2>
            <div class="flex gap-2 overflow-x-auto pb-1">
                @foreach($today as $v)
                    <div class="shrink-0 border border-gray-200 rounded-lg px-4 py-2">
                        <p class="text-sm font-medium text-gray-800">{{ $v->user?->name }}</p>
                        <p class="text-xs text-gray-500">{{ $v->planned_at->format('H:i') }} · {{ $statusLabel[$v->status] ?? $v->status }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('المندوب') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('المشروع') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('الموعد') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('الحضور') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('الانصراف') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">{{ __('الحالة') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($visits as $v)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm text-gray-800">{{ $v->user?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $v->product?->translations->forLocale()->title ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500" dir="ltr">{{ optional($v->planned_at)->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500" dir="ltr">{{ optional($v->check_in_at)->format('H:i') ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500" dir="ltr">{{ optional($v->check_out_at)->format('H:i') ?? '—' }}{{ $v->duration_minutes ? ' ('.$v->duration_minutes.__(' د)') : '' }}</td>
                        <td class="px-4 py-3">
                            @if(filled($v->report))
                                <details class="mb-1 whitespace-pre-wrap"><summary>{{ __('تقرير الزيارة') }}</summary>{{ $v->report }}</details>
                            @endif
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $statusClass[$v->status] ?? 'bg-gray-100' }}">{{ $statusLabel[$v->status] ?? $v->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-left whitespace-nowrap">
                            @if($v->status === 'planned')
                                <form method="POST" action="{{ route('facility.visits.check-in', $v) }}" class="inline visit-action">
                                    @csrf
                                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                                    <button type="submit" class="text-xs text-blue-600 hover:underline">{{ __('تسجيل حضور') }}</button>
                                </form>
                                <form method="POST" action="{{ route('facility.visits.cancel', $v) }}" class="inline mr-2">
                                    @csrf
                                    <button type="submit" class="text-xs text-red-500 hover:underline">{{ __('إلغاء') }}</button>
                                </form>
                            @elseif($v->status === 'checked_in')
                                <form method="POST" action="{{ route('facility.visits.check-out', $v) }}" class="inline visit-action">
                                    @csrf
                                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                                    <button type="submit" class="text-xs text-green-600 hover:underline">{{ __('إنهاء الزيارة') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('لا توجد زيارات بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3">{{ $visits->links() }}</div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// Capture GPS BEFORE allowing the form to submit (previous version raced it).
document.querySelectorAll('form.visit-action').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (f.dataset.geoDone) { return; }
        e.preventDefault();
        var done = function () { f.dataset.geoDone = '1'; f.submit(); };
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

var visitsData = @json($mapData);

if (visitsData.length && document.getElementById('visitsMap')) {
    var map = L.map('visitsMap').setView([visitsData[0].lat, visitsData[0].lng], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
    var bounds = [];
    visitsData.forEach(function (v) {
        var color = v.status === @js(__('مكتملة')) ? '#16a34a' : (v.status === @js(__('في الموقع')) ? '#2563eb' : '#6b7280');
        L.circleMarker([v.lat, v.lng], { radius: 9, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 })
            .addTo(map)
            .bindPopup('<b>' + (v.user || '') + '</b><br>' + v.status + '<br>' + v.time);
        bounds.push([v.lat, v.lng]);
    });
    if (bounds.length > 1) { map.fitBounds(bounds, { padding: [30, 30] }); }
}
</script>
@endsection

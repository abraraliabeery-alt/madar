<div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6">
    @foreach([
        [__('أيام بدون إصابة مع انقطاع'), $kpis['days_since_lti'] ?? __('لا يوجد'), false],
        [__('معدل الإصابات (LTIFR)'), $kpis['ltifr'] ?? '—', ($kpis['lti'] ?? 0) > 0],
        [__('ساعات العمل'), number_format($kpis['man_hours']), false],
        [__('الحوادث المسجلة'), $kpis['total'] . ' · ' . __('مفتوحة') . ' ' . $kpis['open'], $kpis['open'] > 0],
        [__('أيام عمل مفقودة'), $kpis['lost_days'], $kpis['lost_days'] > 0],
    ] as [$l, $v, $alert])
        <div class="p-4 rounded-2xl border" style="border-color:{{ $alert ? 'var(--brand-brown)' : 'var(--brand-border)' }}"><p class="text-xs tone-muted">{{ $l }}</p><p class="text-xl font-bold {{ $alert ? 'tone-text' : '' }}">{{ $v }}</p></div>
    @endforeach
</div>
<p class="text-[11px] tone-muted -mt-4 mb-6">{{ __('LTIFR = إصابات الانقطاع × 200,000 ÷ ساعات العمل (أيام الحضور والعمالة اليومية × 8 ساعات).') }}</p>

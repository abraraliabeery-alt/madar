{{--
    Gantt chart of the schedule (no external library): for each phase the planned dates (outline),
    the dates the logic allows from the critical path (solid; red = critical), the free float until
    the latest finish (dashed), the actual progress, today's line, and the project's task deadlines.
--}}
@php
    $gRows = collect($cpm['rows']);
    $gDates = collect();
    foreach ($gRows as $r) {
        $gDates->push($r['es'], $r['lf'], $r['phase']->start_date, $r['phase']->end_date);
    }
    foreach ($ganttTasks as $t) {
        $gDates->push($t->deadline);
    }
    $gDates = $gDates->filter();
    $gFrom = $gDates->min()->copy()->startOfDay();
    $gTo = $gDates->max()->copy()->startOfDay();
    $gDays = max(1, $gFrom->diffInDays($gTo) + 1);
    $gPos = fn ($d) => round($gFrom->diffInDays($d->copy()->startOfDay(), false) / $gDays * 100, 3);
    $gLen = fn ($a, $b) => max(0.6, round(($a->diffInDays($b) + 1) / $gDays * 100, 3));
    // Axis ticks: weeks for short projects, months otherwise
    $gTicks = [];
    $cursor = $gDays <= 120 ? $gFrom->copy()->startOfWeek() : $gFrom->copy()->startOfMonth();
    while ($cursor->lte($gTo)) {
        if ($cursor->gte($gFrom)) {
            $gTicks[] = $cursor->copy();
        }
        $cursor = $gDays <= 120 ? $cursor->addWeek() : $cursor->addMonth();
    }
    $gToday = now()->between($gFrom, $gTo->copy()->endOfDay()) ? $gPos(now()) : null;
    $gName = fn ($id) => optional($cpm['rows'][$id]['phase'] ?? null)->tr('name') ?? '#' . $id;
@endphp
<div class="bg-white rounded-lg shadow-sm p-5 mt-6" id="gantt">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
        <h2 class="font-semibold"><i class="fas fa-chart-gantt ml-1 tone-text"></i>{{ __('مخطط جانت') }}</h2>
        <div class="flex flex-wrap items-center gap-4 text-xs">
            <span class="flex items-center gap-1"><span class="inline-block w-6 h-3 rounded border-2 border-gray-400"></span>{{ __('المخطط') }}</span>
            <span class="flex items-center gap-1"><span class="inline-block w-6 h-3 rounded bg-indigo-500"></span>{{ __('حسب الربط') }}</span>
            <span class="flex items-center gap-1"><span class="inline-block w-6 h-3 rounded bg-red-500"></span>{{ __('حرجة') }}</span>
            <span class="flex items-center gap-1"><span class="inline-block w-6 h-0 border-t-2 border-dashed border-indigo-400"></span>{{ __('السماحية') }}</span>
            <span class="flex items-center gap-1"><span class="inline-block w-6 h-3 rounded bg-green-500"></span>{{ __('الإنجاز') }}</span>
            <span class="flex items-center gap-1"><i class="fas fa-diamond text-amber-500"></i>{{ __('موعد مهمة') }}</span>
        </div>
    </div>

    <div class="overflow-x-auto" data-no-unify>
        <div style="min-width: {{ max(720, min(2400, $gDays * 6)) }}px">
            {{-- axis --}}
            <div class="flex text-[11px] text-gray-500 border-b">
                <div class="shrink-0 w-48"></div>
                <div class="relative flex-1 h-6">
                    @foreach($gTicks as $tick)
                    <span class="absolute top-0 whitespace-nowrap" style="inset-inline-start: {{ $gPos($tick) }}%">{{ $gDays <= 120 ? $tick->format('m/d') : $tick->translatedFormat('M Y') }}</span>
                    @endforeach
                </div>
            </div>

            @foreach($gRows as $id => $r)
            @php
                $ph = $r['phase'];
                $title = $ph->tr('name') . ' — ' . __('أبكر') . ' ' . $r['es']->format('Y-m-d') . ' → ' . $r['ef']->format('Y-m-d')
                    . ' · ' . __('أخر نهاية') . ' ' . $r['lf']->format('Y-m-d') . ' · ' . __('السماحية') . ' ' . $r['float'] . ' ' . __('يوم')
                    . ($r['preds']->isNotEmpty() ? ' · ' . __('السوابق') . ': ' . $r['preds']->map(fn ($d) => $gName($d->predecessor_id) . ' (' . $d->type . ($d->lag_days ? ($d->lag_days > 0 ? '+' : '') . $d->lag_days : '') . ')')->implode('، ') : '');
            @endphp
            <div class="flex items-center border-b border-gray-100 hover:bg-gray-50" title="{{ $title }}">
                <div class="shrink-0 w-48 py-2 pe-2 text-sm truncate {{ $r['critical'] ? 'font-semibold text-red-700' : '' }}">
                    @if($r['critical'])<i class="fas fa-bolt text-[10px]"></i>@endif {{ $ph->tr('name') }}
                    <span class="block text-[10px] text-gray-400 font-normal">{{ $r['duration'] }} {{ __('يوم') }} · {{ (int) $ph->progress }}%</span>
                </div>
                <div class="relative flex-1 h-10">
                    @foreach($gTicks as $tick)<div class="absolute top-0 bottom-0 border-s border-gray-100" style="inset-inline-start: {{ $gPos($tick) }}%"></div>@endforeach
                    @if($gToday !== null)<div class="absolute top-0 bottom-0 border-s-2 border-dashed border-amber-500 z-10" style="inset-inline-start: {{ $gToday }}%"></div>@endif
                    {{-- planned dates + actual progress --}}
                    @if($ph->start_date && $ph->end_date)
                    <div class="absolute rounded border-2 border-gray-400 overflow-hidden" style="top:3px;height:14px;inset-inline-start: {{ $gPos($ph->start_date) }}%;width: {{ $gLen($ph->start_date, $ph->end_date) }}%">
                        <div class="h-full bg-green-500/80" style="width: {{ min(100, max(0, (int) $ph->progress)) }}%"></div>
                    </div>
                    @endif
                    {{-- logic dates and float --}}
                    <div class="absolute rounded {{ $r['critical'] ? 'bg-red-500' : 'bg-indigo-500' }}" style="top:21px;height:12px;inset-inline-start: {{ $gPos($r['es']) }}%;width: {{ $gLen($r['es'], $r['ef']) }}%"></div>
                    @if($r['float'] > 0)
                    <div class="absolute border-t-2 border-dashed border-indigo-400" style="top:27px;inset-inline-start: {{ $gPos($r['ef']) }}%;width: {{ $gLen($r['ef'], $r['lf']) }}%"></div>
                    @endif
                </div>
            </div>
            @endforeach

            @if($ganttTasks->isNotEmpty())
            <div class="flex items-center border-b border-gray-100">
                <div class="shrink-0 w-48 py-2 pe-2 text-sm font-semibold">{{ __('مواعيد المهام') }} <span class="text-[10px] text-gray-400 font-normal">({{ $ganttTasks->count() }})</span></div>
                <div class="relative flex-1 h-10">
                    @if($gToday !== null)<div class="absolute top-0 bottom-0 border-s-2 border-dashed border-amber-500" style="inset-inline-start: {{ $gToday }}%"></div>@endif
                    @foreach($ganttTasks as $t)
                    <a href="{{ route('facility.tasks.show', $t) }}" class="absolute flex justify-center {{ in_array($t->status, ['done', 'cancelled'], true) ? 'text-green-600' : ($t->deadline->lt(today()) ? 'text-red-600' : 'text-amber-500') }}" style="top:10px;width:0;inset-inline-start: {{ $gPos($t->deadline) }}%" title="{{ $t->getTranslatedName() ?? '#' . $t->id }} — {{ $t->deadline->format('Y-m-d') }}"><i class="fas fa-diamond"></i></a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>
    <p class="text-[11px] tone-muted mt-2">{{ __('الشريط العلوي = تواريخ المرحلة المخططة مع نسبة الإنجاز، والسفلي = ما يسمح به الربط (أبكر بداية ونهاية)، والخط المتقطع = السماحية حتى آخر نهاية. الأحمر على المسار الحرج: أي تأخير فيه يؤخر نهاية المشروع.') }}</p>
</div>

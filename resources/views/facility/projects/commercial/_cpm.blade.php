{{-- المسار الحرج: ربط المراحل ببعض وبجدول الكميات --}}
@php
    $rows = $cpm['rows'];
    $span = max(1, $cpm['span'] ?? 1);
    $phaseName = fn ($id) => optional($rows[$id]['phase'] ?? null)->tr('name') ?? '#' . $id;
@endphp
<div class="bg-white rounded-lg shadow-sm p-5 mt-6">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
        <h2 class="font-semibold"><i class="fas fa-diagram-project ml-1 tone-text"></i>{{ __('المسار الحرج') }}</h2>
        <div class="flex items-center gap-3 text-sm">
            <span>{{ __('نهاية المشروع حسب الربط') }}: <strong>{{ $cpm['finish']?->format('Y-m-d') }}</strong></span>
            @if($canSchedule)
            <form method="POST" action="{{ route('facility.projects.phases.sync', $project) }}">@csrf<button class="btn btn-sm btn-outline-primary" title="{{ __('نسبة كل مرحلة = قيمة المعتمد في المستخلصات لبنودها ÷ قيمة بنودها') }}"><i class="fas fa-rotate me-1"></i>{{ __('تحديث الإنجاز من المستخلصات') }}</button></form>
            @endif
        </div>
    </div>
    @if($cpm['cycle'])<div class="mb-3 rounded-lg tone-alert px-4 py-2 text-sm">{{ __('توجد حلقة مغلقة في ربط المراحل — راجع السوابق') }}</div>@endif

    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('المرحلة') }}</th><th>{{ __('المدة') }}</th><th>{{ __('السوابق') }}</th><th>{{ __('أبكر بداية/نهاية') }}</th><th>{{ __('أخر بداية/نهاية') }}</th><th>{{ __('السماحية') }}</th><th style="min-width:14rem">{{ __('المخطط حسب الربط') }}</th><th>{{ __('إنجاز البنود') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($rows as $id => $r)
            <tr class="{{ $r['critical'] ? 'font-semibold' : '' }}">
                <td>{{ $r['phase']->tr('name') }} @if($r['critical'])<span class="text-[11px] tone-text"><i class="fas fa-bolt"></i> {{ __('حرجة') }}</span>@endif</td>
                <td>{{ $r['duration'] }} {{ __('يوم') }}</td>
                <td class="text-xs">@foreach($r['preds'] as $d){{ $phaseName($d->predecessor_id) }} ({{ $d->type }}{{ $d->lag_days ? ($d->lag_days > 0 ? '+' : '') . $d->lag_days : '' }})@if(!$loop->last)، @endif @endforeach</td>
                <td class="text-xs">{{ $r['es']->format('Y-m-d') }}<br>{{ $r['ef']->format('Y-m-d') }}</td>
                <td class="text-xs">{{ $r['ls']->format('Y-m-d') }}<br>{{ $r['lf']->format('Y-m-d') }}</td>
                <td class="{{ $r['float'] <= 0 ? 'tone-text' : '' }}">{{ $r['float'] }}</td>
                <td>
                    <div class="relative h-5 rounded tone-faint" data-no-unify>
                        <div class="absolute top-0 bottom-0 rounded {{ $r['critical'] ? 'tone-bar' : 'tone-track' }}" style="inset-inline-start:{{ round($r['offset'] / $span * 100, 2) }}%;width:{{ max(1, round($r['duration'] / $span * 100, 2)) }}%"></div>
                    </div>
                </td>
                <td>{{ $r['boq_progress'] !== null ? $r['boq_progress'] . '%' : '—' }} <span class="text-[11px] tone-muted">({{ count($r['boq']) }} {{ __('بند') }})</span></td>
                <td>
                    @if($canSchedule)
                    <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('ربط') }}</summary>
                        <form method="POST" action="{{ route('facility.projects.phases.links', [$project, $r['phase']]) }}" class="grid gap-1 mt-1" style="min-width:18rem">@csrf
                            <p class="text-xs font-semibold">{{ __('السوابق') }}</p>
                            @php $existing = $r['preds']->values(); @endphp
                            @for($i = 0; $i < max(2, $existing->count() + 1); $i++)
                                @php $d = $existing[$i] ?? null; @endphp
                                <div class="grid grid-cols-3 gap-1">
                                    <select name="preds[{{ $i }}][predecessor_id]"><option value="">—</option>@foreach($rows as $oid => $o)@if($oid !== $id)<option value="{{ $oid }}" @selected($d && $d->predecessor_id == $oid)>{{ $o['phase']->tr('name') }}</option>@endif @endforeach</select>
                                    <select name="preds[{{ $i }}][type]"><option value="FS" @selected(!$d || $d->type === 'FS')>{{ __('بعد نهايتها') }}</option><option value="SS" @selected($d && $d->type === 'SS')>{{ __('مع بدايتها') }}</option></select>
                                    <input type="number" name="preds[{{ $i }}][lag_days]" value="{{ $d->lag_days ?? 0 }}" title="{{ __('أيام الفاصل') }}">
                                </div>
                            @endfor
                            <p class="text-xs font-semibold mt-1">{{ __('بنود جدول الكميات') }}</p>
                            <select name="boq[]" multiple size="5">@foreach($boq as $b)<option value="{{ $b->id }}" @selected(in_array($b->id, $r['boq']))>{{ $b->code }} — {{ \Illuminate\Support\Str::limit($b->tr('description'), 40) }}</option>@endforeach</select>
                            <button class="btn btn-sm btn-primary">{{ __('حفظ') }}</button>
                        </form>
                    </details>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <p class="text-[11px] tone-muted mt-2">{{ __('المدة من تواريخ المرحلة. المرحلة التي لها سابقة تبدأ حسب الربط (بعد نهاية السابقة أو مع بدايتها + الفاصل)، والسماحية صفر = مرحلة حرجة أي تأخير فيها يؤخر المشروع.') }}</p>
</div>

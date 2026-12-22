@php
    $canEditDaily = $can('site.daily.edit');
    $canApprove = $can('site.daily.approve');
    $trades = \App\Support\SiteLabels::map(\App\Support\SiteLabels::TRADES);
    $weather = \App\Support\SiteLabels::map(\App\Support\SiteLabels::WEATHER);
    $editable = $report && $report->status !== 'approved' && $canEditDaily;
@endphp

<div class="grid lg:grid-cols-3 gap-6">
    {{-- Reports list --}}
    <div class="bg-white rounded-lg shadow-sm p-4">
        @if($canEditDaily)
        <form method="POST" action="{{ route('facility.projects.site.daily.store', $project) }}" class="flex gap-2 items-end mb-4">
            @csrf
            <div class="flex-1"><label>{{ __('تاريخ التقرير') }}</label><input type="date" name="report_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="w-full"></div>
            <button class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('تقرير') }}</button>
            <label class="w-full inline-flex items-center gap-2 text-xs"><input type="checkbox" name="copy_previous" value="1" checked> {{ __('انسخ العمالة والبنود من آخر تقرير') }}</label>
        </form>
        @endif
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العمالة') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
                @forelse($reports as $r)
                    <tr class="{{ $report && $report->id === $r->id ? 'tone-soft' : '' }}">
                        <td><a href="{{ route('facility.projects.site', [$project, 'tab' => 'daily', 'report' => $r->id]) }}">{{ $r->report_date->format('Y-m-d') }}</a>@if($r->work_stopped) <i class="fas fa-ban tone-text" title="{{ __('توقف العمل') }}"></i>@endif</td>
                        <td>{{ (int) $r->labour_sum_workers }}</td>
                        <td>{{ $fmt($r->labour_sum_cost, 0) }}</td>
                        <td class="text-xs {{ $r->status === 'submitted' ? 'tone-text font-semibold' : '' }}">{{ $status($r->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center tone-muted py-6">{{ __('لا توجد تقارير يومية بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Report editor --}}
    <div class="lg:col-span-2">
        @if(!$report)
            <div class="bg-white rounded-lg shadow-sm p-8 text-center tone-muted">{{ __('اختر تقريرا من القائمة أو أنشئ تقرير اليوم') }}</div>
        @else
            <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
                <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
                    <h2 class="text-lg font-bold">{{ __('التقرير اليومي') }} — {{ $report->report_date->format('Y-m-d') }} <span class="text-xs tone-muted">({{ $status($report->status) }})</span></h2>
                    <div class="flex gap-2">
                        @if($report->status === 'draft' && $canEditDaily)
                            <form method="POST" action="{{ route('facility.projects.site.daily.submit', [$project, $report]) }}">@csrf<button class="btn btn-outline-primary btn-sm"><i class="fas fa-paper-plane me-1"></i>{{ __('رفع للاعتماد') }}</button></form>
                        @endif
                        @if($report->status !== 'approved' && $canApprove)
                            <form method="POST" action="{{ route('facility.projects.site.daily.approve', [$project, $report]) }}" onsubmit="return confirm(@js(__('اعتماد التقرير ينزل تكلفة العمالة اليومية والمعدات على المشروع. تكمل؟')))">@csrf<button class="btn btn-primary btn-sm"><i class="fas fa-check me-1"></i>{{ __('اعتماد') }}</button></form>
                        @endif
                        @if($report->status !== 'approved' && $canEditDaily)
                            <form method="POST" action="{{ route('facility.projects.site.daily.destroy', [$project, $report]) }}" onsubmit="return confirm(@js(__('تحذف التقرير؟')))">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button></form>
                        @endif
                    </div>
                </div>
                <p class="text-xs tone-muted mb-4"><i class="fas fa-user-check me-1"></i>{{ __('موظفو الشركة الحاضرون في الموقع حسب الحضور') }}: <strong>{{ $staff }}</strong> — {{ __('تكلفتهم تحسب من الحضور، والتقرير يسجل العمالة اليومية المستأجرة وعمالة مقاولي الباطن') }}</p>

                <form method="POST" action="{{ route('facility.projects.site.daily.update', [$project, $report]) }}" @if($editable) data-autosave="daily-{{ $report->id }}" @endif>
                    @csrf @method('PUT')
                    <fieldset @disabled(!$editable)>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                        <div><label>{{ __('الطقس') }}</label>
                            <select name="weather" class="w-full"><option value="">—</option>@foreach($weather as $k => $l)<option value="{{ $k }}" @selected($report->weather === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div><label>{{ __('الحرارة °م') }}</label><input type="number" step="0.1" name="temperature" value="{{ $report->temperature }}" class="w-full"></div>
                        <div><label>{{ __('ساعات العمل') }}</label><input type="number" step="0.5" name="work_hours" value="{{ $report->work_hours }}" class="w-full"></div>
                        <div class="flex items-end"><label class="inline-flex items-center gap-2"><input type="checkbox" name="work_stopped" value="1" @checked($report->work_stopped)>{{ __('توقف العمل') }}</label></div>
                    </div>
                    <div class="mb-4">
                        @include('components.translations-repeater', [
                            'locales' => config('locales.available', []),
                            'namePrefix' => 'translations',
                            'fields' => [
                                ['key' => 'work_done', 'label' => __('الأعمال المنفذة'), 'type' => 'textarea', 'rows' => 3],
                                ['key' => 'obstacles', 'label' => __('المعوقات'), 'type' => 'textarea', 'rows' => 3],
                                ['key' => 'notes', 'label' => __('ملاحظات'), 'type' => 'textarea', 'rows' => 3],
                            ],
                            'items' => $report->translations->map(fn ($t) => ['locale' => $t->locale, 'work_done' => $t->work_done, 'obstacles' => $t->obstacles, 'notes' => $t->notes])->values()->all(),
                        ])
                    </div>

                    <h3 class="font-semibold mb-2">{{ __('العمالة') }}</h3>
                    <div class="overflow-x-auto mb-4">
                    <table class="w-full text-sm" @if($editable) data-grid="labour" @endif>
                        <thead><tr><th>{{ __('المهنة') }}</th><th>{{ __('مقاول باطن') }}</th><th>{{ __('البند') }}</th><th>{{ __('العدد') }}</th><th>{{ __('الساعات') }}</th><th>{{ __('اليومية') }}</th><th>{{ __('التكلفة') }}</th></tr></thead>
                        <tbody>
                        @php $rows = $report->labour->values(); $blank = $editable ? max(3, 6 - $rows->count()) : 0; @endphp
                        @foreach($rows->concat(array_fill(0, $blank, null)) as $i => $l)
                            <tr>
                                <td><select name="labour[{{ $i }}][trade]">@foreach($trades as $k => $t)<option value="{{ $k }}" @selected(($l->trade ?? '') === $k)>{{ $t }}</option>@endforeach</select></td>
                                <td><select name="labour[{{ $i }}][subcontract_id]"><option value="">{{ __('عمالة يومية') }}</option>@foreach($subcontracts as $s)<option value="{{ $s->id }}" @selected(($l->subcontract_id ?? null) == $s->id)>{{ \Illuminate\Support\Str::limit($s->tr('subcontractor_name'), 30) }}</option>@endforeach</select></td>
                                <td><select name="labour[{{ $i }}][boq_item_id]"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}" @selected(($l->boq_item_id ?? null) == $b->id)>{{ $boqLabel($b) }}</option>@endforeach</select></td>
                                <td><input type="number" min="0" name="labour[{{ $i }}][workers]" value="{{ $l->workers ?? '' }}" style="width:5rem"></td>
                                <td><input type="number" step="0.5" min="0" name="labour[{{ $i }}][hours]" value="{{ $l->hours ?? '' }}" style="width:5rem"></td>
                                <td><input type="number" step="0.01" min="0" name="labour[{{ $i }}][daily_rate]" value="{{ $l && !$l->subcontract_id ? $l->daily_rate : '' }}" style="width:6rem"></td>
                                <td class="text-xs">{{ $l ? ($l->subcontract_id ? __('على المقاول') : $fmt($l->cost)) : '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                    <p class="text-[11px] tone-muted mb-4">{{ __('عمالة مقاول الباطن تسجل عددا فقط (تكلفتها في مستخلصاته). العمالة اليومية: التكلفة = العدد × اليومية، وتنزل على المشروع عند اعتماد التقرير.') }}</p>

                    <h3 class="font-semibold mb-2">{{ __('الكميات المنفذة اليوم') }}</h3>
                    <table class="w-full text-sm mb-4" @if($editable) data-grid="progress" @endif>
                        <thead><tr><th>{{ __('البند') }}</th><th>{{ __('الكمية اليوم') }}</th><th>{{ __('المسجل في التقارير المعتمدة') }}</th></tr></thead>
                        <tbody>
                        @php $prog = $report->progress->values(); $blankP = $editable ? max(2, 4 - $prog->count()) : 0; @endphp
                        @foreach($prog->concat(array_fill(0, $blankP, null)) as $i => $p)
                            <tr>
                                <td><select name="progress[{{ $i }}][boq_item_id]" class="w-full"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}" @selected(($p->boq_item_id ?? null) == $b->id)>{{ $boqLabel($b) }}</option>@endforeach</select></td>
                                <td><input type="number" step="0.001" min="0" name="progress[{{ $i }}][quantity]" value="{{ $p && (float) $p->quantity > 0 ? $p->quantity : '' }}" style="width:7rem"></td>
                                <td class="text-xs tone-muted">@if($p){{ $qty($reported[$p->boq_item_id] ?? 0) }} / {{ $qty(optional($boq->firstWhere('id', $p->boq_item_id))->quantity) }}@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </fieldset>
                    @if($editable)<button class="btn btn-primary"><i class="fas fa-save me-1"></i>{{ __('حفظ التقرير') }}</button>@endif
                </form>
            </div>

            {{-- Site photos: the phone's camera opens directly --}}
            <div class="bg-white rounded-lg shadow-sm p-5 mb-4" id="daily-photos">
                <h3 class="font-semibold mb-3"><i class="fas fa-camera me-1"></i>{{ __('صور الموقع') }} ({{ $photos->count() }})</h3>
                @if($photos->isNotEmpty())
                    <div class="grid grid-cols-3 md:grid-cols-6 gap-2 mb-3">
                        @foreach($photos as $ph)
                            @php $rev = $ph->revisions->first(); @endphp
                            @if($rev)<a href="{{ route('facility.projects.site.daily.photo', [$project, $rev]) }}" target="_blank"><img src="{{ route('facility.projects.site.daily.photo', [$project, $rev]) }}" alt="{{ $ph->title }}" loading="lazy" class="w-full h-24 object-cover rounded"></a>@endif
                        @endforeach
                    </div>
                @endif
                @if($editable)
                <form method="POST" action="{{ route('facility.projects.site.daily.photos', [$project, $report]) }}" enctype="multipart/form-data" class="flex flex-wrap gap-2 items-center">
                    @csrf
                    <label class="btn btn-outline-primary mb-0"><i class="fas fa-camera me-1"></i>{{ __('تصوير / اختيار صور') }}
                        <input type="file" name="photos[]" accept="image/*" capture="environment" multiple required class="hidden" onchange="this.closest('form').querySelector('[data-count]').textContent = this.files.length ? this.files.length + ' ✓' : ''">
                    </label>
                    <span data-count class="text-sm"></span>
                    <button class="btn btn-primary"><i class="fas fa-upload me-1"></i>{{ __('رفع') }}</button>
                </form>
                @endif
            </div>

            {{-- Equipment on the day --}}
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h3 class="font-semibold mb-3">{{ __('المعدات في الموقع') }}</h3>
                <table class="w-full text-sm mb-3">
                    <thead><tr><th>{{ __('المعدة') }}</th><th>{{ __('ساعات التشغيل') }}</th><th>{{ __('توقف') }}</th><th>{{ __('ديزل لتر') }}</th><th>{{ __('التكلفة') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse($report->equipmentLogs as $log)
                        <tr>
                            <td>{{ $log->equipment->code }} — {{ $log->equipment->tr('name') }}</td>
                            <td>{{ $qty($log->hours) }}</td><td>{{ $qty($log->idle_hours) }}</td><td>{{ $log->fuel_litres ? $qty($log->fuel_litres) : '—' }}</td>
                            <td>{{ $fmt($log->cost) }} @if(!$log->project_cost_entry_id)<span class="text-[11px] tone-muted">({{ __('عند الاعتماد') }})</span>@endif</td>
                            <td>@if($editable)<form method="POST" action="{{ route('facility.projects.site.equipment.destroy', [$project, $log]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button></form>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center tone-muted py-3">{{ __('لا توجد معدات مسجلة في هذا اليوم') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if($editable && $equipmentList->isNotEmpty())
                <form method="POST" action="{{ route('facility.projects.site.equipment.store', $project) }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end">
                    @csrf
                    <input type="hidden" name="daily_report_id" value="{{ $report->id }}">
                    <div class="col-span-2"><label>{{ __('المعدة') }}</label><select name="equipment_id" class="w-full" required>@foreach($equipmentList as $e)<option value="{{ $e->id }}">{{ $e->code }} — {{ $e->tr('name') }} ({{ $fmt($e->hourly_rate, 0) }}/{{ __('ساعة') }})</option>@endforeach</select></div>
                    <div><label>{{ __('ساعات') }}</label><input type="number" step="0.25" min="0.25" max="24" name="hours" required class="w-full"></div>
                    <div><label>{{ __('توقف') }}</label><input type="number" step="0.25" min="0" name="idle_hours" class="w-full"></div>
                    <div><label>{{ __('البند') }}</label><select name="boq_item_id" class="w-full"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}">{{ $boqLabel($b) }}</option>@endforeach</select></div>
                    <div><button class="btn btn-outline-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
                </form>
                @elseif($equipmentList->isEmpty())
                    <p class="text-xs tone-muted">{{ __('سجل معدات الشركة أولا من صفحة المعدات') }}</p>
                @endif
            </div>
        @endif
    </div>
</div>

<style>
    /* phones: comfortable targets, no zoom on focus */
    @media (max-width: 640px) {
        [data-grid] input, [data-grid] select { min-width: 5.5rem; font-size: 16px; padding: .45rem; }
        #daily-photos img { height: 5.5rem; }
    }
</style>

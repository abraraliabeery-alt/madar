@php
    $canHse = $can('hse.edit');
    $incTypes = \App\Support\SiteLabels::map(\App\Support\SiteLabels::INCIDENT_TYPES);
    $sev = \App\Support\SiteLabels::map(\App\Support\SiteLabels::SEVERITIES);
@endphp

@include('facility.site-ops._kpis', ['kpis' => $kpis])

<div class="grid lg:grid-cols-2 gap-6 mb-6">
    {{-- Inspections --}}
    <div class="bg-white rounded-lg shadow-sm p-4">
        <h3 class="font-semibold mb-3"><i class="fas fa-list-check me-1"></i>{{ __('فحوصات الجودة والسلامة') }}</h3>
        @if($canHse && $templates->isNotEmpty())
            <details class="mb-4">
                <summary class="cursor-pointer tone-text text-sm font-semibold">{{ __('فحص جديد') }}</summary>
                @foreach($templates as $tpl)
                <form method="POST" action="{{ route('facility.projects.site.hse.inspections.store', $project) }}" class="mt-3 p-3 rounded-lg border" style="border-color:var(--brand-border)">
                    @csrf
                    <input type="hidden" name="inspection_template_id" value="{{ $tpl->id }}">
                    <p class="font-semibold mb-2">{{ $tpl->tr('name') }} <span class="text-xs tone-muted">({{ $tpl->kind === 'quality' ? __('جودة') : __('سلامة') }})</span></p>
                    <div class="grid grid-cols-2 gap-2 mb-2">
                        <div><label>{{ __('التاريخ') }}</label><input type="date" name="inspection_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="w-full"></div>
                        <div><label>{{ __('البند') }}</label><select name="boq_item_id" class="w-full"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}">{{ $boqLabel($b) }}</option>@endforeach</select></div>
                    </div>
                    <table class="w-full text-sm mb-2">
                        @foreach($tpl->items as $it)
                            <tr><td>{{ $it->tr('text') }}</td>
                                <td class="whitespace-nowrap text-xs">
                                    <label class="me-2"><input type="radio" name="answers[{{ $it->id }}]" value="pass" checked> {{ __('مطابق') }}</label>
                                    <label class="me-2"><input type="radio" name="answers[{{ $it->id }}]" value="fail"> {{ __('غير مطابق') }}</label>
                                    <label><input type="radio" name="answers[{{ $it->id }}]" value="na"> {{ __('لا ينطبق') }}</label>
                                </td></tr>
                        @endforeach
                    </table>
                    @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'notes', 'label' => __('ملاحظات'), 'type' => 'textarea', 'rows' => 2]]])
                    <div class="flex flex-wrap gap-3 items-center">
                        <label class="text-sm"><input type="checkbox" name="raise_ncr" value="1" checked> {{ __('افتح تقرير عدم مطابقة إذا وجد بند غير مطابق') }}</label>
                        @if($subcontracts->isNotEmpty())<select name="subcontract_id" class="text-sm"><option value="">{{ __('المسؤول: الشركة') }}</option>@foreach($subcontracts as $s)<option value="{{ $s->id }}">{{ \Illuminate\Support\Str::limit($s->tr('subcontractor_name'), 30) }}</option>@endforeach</select>@endif
                        <button class="btn btn-primary btn-sm">{{ __('حفظ الفحص') }}</button>
                    </div>
                </form>
                @endforeach
            </details>
        @elseif($templates->isEmpty())
            <p class="text-xs tone-muted mb-3">{{ __('لا توجد قوائم فحص. أضفها من صفحة الجودة والسلامة.') }}</p>
        @endif
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('القائمة') }}</th><th>{{ __('البند') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('الفاحص') }}</th></tr></thead>
            <tbody>
            @forelse($inspections as $in)
                <tr><td>{{ $in->inspection_date->format('Y-m-d') }}</td><td>{{ $in->template?->tr('name') }}</td><td class="text-xs">{{ $in->boqItem?->code ?? '—' }}</td>
                    <td class="{{ $in->result === 'fail' ? 'tone-text font-semibold' : '' }}">{{ $status($in->result) }} @if($in->score !== null)<span class="text-xs tone-muted">{{ $in->score }}%</span>@endif</td>
                    <td class="text-xs">{{ $in->inspector?->name }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-center tone-muted py-4">{{ __('لا توجد فحوصات') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    {{-- NCRs --}}
    <div class="bg-white rounded-lg shadow-sm p-4">
        <h3 class="font-semibold mb-3"><i class="fas fa-triangle-exclamation me-1"></i>{{ __('تقارير عدم المطابقة') }}</h3>
        @if($canHse)
        <details class="mb-4">
            <summary class="cursor-pointer tone-text text-sm font-semibold">{{ __('تقرير عدم مطابقة جديد') }}</summary>
            <form method="POST" action="{{ route('facility.projects.site.hse.ncrs.store', $project) }}" class="grid grid-cols-2 gap-2 mt-3">
                @csrf
                <div class="col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true], ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 2]], 'items' => []])</div>
                <div><label>{{ __('البند') }}</label><select name="boq_item_id" class="w-full"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}">{{ $boqLabel($b) }}</option>@endforeach</select></div>
                <div><label>{{ __('المسؤول') }}</label><select name="subcontract_id" class="w-full"><option value="">{{ __('الشركة') }}</option>@foreach($subcontracts as $s)<option value="{{ $s->id }}">{{ \Illuminate\Support\Str::limit($s->tr('subcontractor_name'), 30) }}</option>@endforeach</select></div>
                <div><label>{{ __('الدرجة') }}</label><select name="severity" class="w-full"><option value="minor">{{ __('بسيطة') }}</option><option value="major">{{ __('جسيمة') }}</option></select></div>
                <div><label>{{ __('موعد المعالجة') }}</label><input type="date" name="due_date" value="{{ today()->addDays(7)->toDateString() }}" class="w-full"></div>
                <div class="col-span-2"><button class="btn btn-primary btn-sm">{{ __('فتح التقرير') }}</button></div>
            </form>
        </details>
        @endif
        @forelse($ncrs as $n)
            <div class="p-3 rounded-lg border mb-2" style="border-color:{{ $n->is_overdue ? 'var(--brand-brown)' : 'var(--brand-border)' }}">
                <div class="flex justify-between gap-2">
                    <p class="font-semibold text-sm">{{ $n->ref }} — {{ $n->tr('title') }}</p>
                    <span class="text-xs {{ $n->status !== 'closed' ? 'tone-text font-semibold' : 'tone-muted' }}">{{ $status($n->status) }}</span>
                </div>
                <p class="text-xs tone-muted">{{ $n->severity === 'major' ? __('جسيمة') : __('بسيطة') }} · {{ $n->subcontract ? $n->subcontract->tr('subcontractor_name') : __('الشركة') }} @if($n->boqItem)· {{ $n->boqItem->code }}@endif @if($n->due_date)· {{ __('موعد المعالجة') }} {{ $n->due_date->format('Y-m-d') }}@if($n->is_overdue) <strong class="tone-text">{{ __('متأخر') }}</strong>@endif @endif</p>
                @if($n->tr('description'))<p class="text-xs whitespace-pre-line mt-1">{{ $n->tr('description') }}</p>@endif
                @if($n->tr('corrective_action'))<p class="text-xs mt-1"><strong>{{ __('الإجراء التصحيحي') }}:</strong> {{ $n->tr('corrective_action') }}</p>@endif
                @if($canHse && $n->status !== 'closed')
                <form method="POST" action="{{ route('facility.projects.site.hse.ncrs.update', [$project, $n]) }}" class="grid grid-cols-2 gap-2 mt-2">
                    @csrf
                    <div class="col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'root_cause', 'label' => __('السبب الجذري')], ['key' => 'corrective_action', 'label' => __('الإجراء التصحيحي')]], 'items' => $n->translations->map(fn ($t) => ['locale' => $t->locale, 'root_cause' => $t->root_cause, 'corrective_action' => $t->corrective_action])->values()->all()])</div>
                    <select name="status"><option value="action_taken" @selected($n->status === 'open')>{{ __('تم الإجراء') }}</option><option value="closed">{{ __('إغلاق') }}</option><option value="open">{{ __('مفتوح') }}</option></select>
                    <button class="btn btn-sm btn-outline-primary">{{ __('تحديث') }}</button>
                </form>
                @endif
            </div>
        @empty
            <p class="text-center tone-muted py-4 text-sm">{{ __('لا توجد تقارير عدم مطابقة') }}</p>
        @endforelse
    </div>
</div>

{{-- Incidents --}}
<div class="bg-white rounded-lg shadow-sm p-4">
    <h3 class="font-semibold mb-3"><i class="fas fa-kit-medical me-1"></i>{{ __('سجل الحوادث') }}</h3>
    @if($canHse)
    <details class="mb-4">
        <summary class="cursor-pointer tone-text text-sm font-semibold">{{ __('تسجيل حادث أو حادث وشيك') }}</summary>
        <form method="POST" action="{{ route('facility.projects.site.hse.incidents.store', $project) }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 mt-3 items-end">
            @csrf
            <div><label>{{ __('الوقت') }}</label><input type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="w-full" required></div>
            <div><label>{{ __('النوع') }}</label><select name="type" class="w-full">@foreach($incTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label>{{ __('الخطورة') }}</label><select name="severity" class="w-full">@foreach($sev as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label>{{ __('المصابون') }}</label><input type="number" min="0" name="injured_count" value="0" class="w-full"></div>
            <div><label>{{ __('أيام الانقطاع') }}</label><input type="number" min="0" name="lost_days" value="0" class="w-full"></div>
            <div class="col-span-2 md:col-span-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true], ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 2]], 'items' => []])</div>
            <div><button class="btn btn-primary w-full">{{ __('تسجيل') }}</button></div>
        </form>
    </details>
    @endif
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الوقت') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الخطورة') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('أيام الانقطاع') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
        <tbody>
        @forelse($incidents as $inc)
            <tr>
                <td>{{ $inc->ref }}</td><td class="text-xs">{{ $inc->occurred_at->format('Y-m-d H:i') }}</td><td>{{ $incTypes[$inc->type] ?? $inc->type }}</td><td>{{ $sev[$inc->severity] ?? '' }}</td>
                <td>{{ $inc->tr('title') }} @if($inc->tr('corrective_action'))<p class="text-[11px] tone-muted">{{ __('الإجراء') }}: {{ $inc->tr('corrective_action') }}</p>@endif</td>
                <td>{{ $inc->lost_days }}</td>
                <td>
                    @if($inc->status === 'open' && $canHse)
                        <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('إغلاق') }}</summary>
                            <form method="POST" action="{{ route('facility.projects.site.hse.incidents.close', [$project, $inc]) }}" class="grid gap-1 mt-1">@csrf
                                @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'root_cause', 'label' => __('السبب الجذري'), 'requiredFirst' => true], ['key' => 'corrective_action', 'label' => __('الإجراء التصحيحي'), 'required' => true]], 'items' => []])
                                <button class="btn btn-sm btn-outline-primary">{{ __('إغلاق') }}</button>
                            </form></details>
                    @else
                        <span class="text-xs">{{ $status($inc->status) }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center tone-muted py-4">{{ __('لا توجد حوادث مسجلة') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

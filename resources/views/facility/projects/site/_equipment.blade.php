@php $canLog = $can('equipment.edit') || $can('site.daily.edit'); @endphp

<div class="grid grid-cols-2 md:grid-cols-3 gap-3 mb-6">
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('ساعات التشغيل على المشروع') }}</p><p class="text-xl font-bold">{{ $qty($byEquipment->sum('h')) }}</p></div>
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('تكلفة المعدات المحملة') }}</p><p class="text-xl font-bold">{{ $fmt($byEquipment->sum('c')) }}</p></div>
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('عدد المعدات التي عملت') }}</p><p class="text-xl font-bold">{{ $byEquipment->count() }}</p></div>
</div>

@if($canLog && $equipmentList->isNotEmpty())
<div class="bg-white rounded-lg shadow-sm p-4 mb-6">
    <h3 class="font-semibold mb-3">{{ __('تسجيل ساعات تشغيل') }}</h3>
    <form method="POST" action="{{ route('facility.projects.site.equipment.store', $project) }}" class="grid grid-cols-2 md:grid-cols-7 gap-2 items-end">
        @csrf
        <div class="col-span-2"><label>{{ __('المعدة') }}</label><select name="equipment_id" class="w-full" required>@foreach($equipmentList as $e)<option value="{{ $e->id }}">{{ $e->code }} — {{ $e->tr('name') }} ({{ $fmt($e->hourly_rate, 0) }}/{{ __('ساعة') }})</option>@endforeach</select></div>
        <div><label>{{ __('التاريخ') }}</label><input type="date" name="log_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="w-full"></div>
        <div><label>{{ __('ساعات') }}</label><input type="number" step="0.25" min="0.25" max="24" name="hours" required class="w-full"></div>
        <div><label>{{ __('ديزل لتر') }}</label><input type="number" step="0.1" min="0" name="fuel_litres" class="w-full"></div>
        <div><label>{{ __('البند') }}</label><select name="boq_item_id" class="w-full"><option value="">—</option>@foreach($boq as $b)<option value="{{ $b->id }}">{{ $boqLabel($b) }}</option>@endforeach</select></div>
        <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('تسجيل') }}</button></div>
    </form>
    <p class="text-[11px] tone-muted mt-2">{{ __('التكلفة = الساعات × سعر الساعة للمعدة، وتنزل على المشروع فورا (مدين تكلفة المعدات / دائن تكاليف معدات محملة على المشاريع).') }}</p>
</div>
@endif

<div class="bg-white rounded-lg shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المعدة') }}</th><th>{{ __('البند') }}</th><th>{{ __('ساعات') }}</th><th>{{ __('السعر') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('المصدر') }}</th><th></th></tr></thead>
        <tbody>
        @forelse($logs as $log)
            <tr>
                <td>{{ $log->log_date->format('Y-m-d') }}</td>
                <td>{{ $log->equipment->code }} — {{ $log->equipment->tr('name') }}</td>
                <td class="text-xs">{{ $log->boqItem?->code ?? '—' }}</td>
                <td>{{ $qty($log->hours) }}</td><td>{{ $fmt($log->rate) }}</td>
                <td>{{ $fmt($log->cost) }} @if(!$log->project_cost_entry_id)<span class="text-[11px] tone-muted">({{ __('عند الاعتماد') }})</span>@endif</td>
                <td class="text-xs">@if($log->daily_report_id)<a href="{{ route('facility.projects.site', [$project, 'tab' => 'daily', 'report' => $log->daily_report_id]) }}">{{ __('تقرير يومي') }}</a>@else{{ __('مباشر') }}@endif</td>
                <td>@if($canLog && !$log->daily_report_id)<form method="POST" action="{{ route('facility.projects.site.equipment.destroy', [$project, $log]) }}" onsubmit="return confirm(@js(__('تحذف السجل وتعكس تكلفته؟')))">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button></form>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center tone-muted py-6">{{ __('لا توجد ساعات تشغيل مسجلة على المشروع') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

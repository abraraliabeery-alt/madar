{{-- مقاولو الباطن: عقد بقيمة وضمان، ومستخلصات بنسبة الإنجاز التراكمية تتحول لفواتير مورد (ذمم دائنة وتكلفة على المشروع) --}}
<div class="flex justify-end gap-3 mb-3 text-sm"><a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'claims']) }}">{{ __('المطالبات والغرامات والمحتجز') }}</a>@if(\App\Support\FacilityAccess::canOpen('facility.subcontractors.index'))<a href="{{ route('facility.subcontractors.index') }}">{{ __('سجل مقاولي الباطن والضمانات') }}</a>@endif</div>
@if($canEdit)
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-4"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('مقاول باطن جديد') }}</h2>
    <form method="POST" action="{{ route('facility.projects.subcontracts.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        @csrf
        <div class="col-span-2 md:col-span-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'subcontractor_name', 'label' => __('اسم مقاول الباطن'), 'requiredFirst' => true], ['key' => 'scope', 'label' => __('نطاق العمل'), 'placeholder' => __('مثال: أعمال الكهرباء')]]])</div>
        <div><label>{{ __('الجوال') }}</label><input name="phone" class="w-full" dir="ltr"></div>
        <div><label>{{ __('قيمة العقد') }}</label><input type="number" step="0.01" min="0" name="value" required class="w-full"></div>
        <div><label>{{ __('نسبة الضمان المحتجز %') }}</label><input type="number" step="0.5" min="0" max="20" name="retention_rate" value="10" class="w-full"></div>
        <div><label>{{ __('البداية') }}</label><input type="date" name="start_date" class="w-full"></div>
        <div><label>{{ __('النهاية') }}</label><input type="date" name="end_date" class="w-full"></div>
        <div class="col-span-2"><label>{{ __('بند جدول الكميات (لتحميل تكلفته على البند)') }}</label>
            <select name="boq_item_id" class="w-full">
                <option value="">{{ __('— بدون —') }}</option>
                @foreach($boq->filter(fn ($i) => !$i->variation_order_id || $i->variationOrder?->status === 'approved') as $bi)
                    <option value="{{ $bi->id }}">{{ $bi->code }} — {{ \Illuminate\Support\Str::limit($bi->tr('description'), 60) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-span-2 md:col-span-4"><x-custom-fields entity="subcontract" :facility-id="$project->facility_id" /></div>
        <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
    </form>
</div>
@endif

@php
    $cfSubFields = \App\Support\CustomFields::fields('subcontract', $project->facility_id);
    $cfSubVals = \App\Support\CustomFields::valuesForMany('subcontract', $subcontracts->pluck('id'), $project->facility_id);
@endphp
@forelse($subcontracts as $sub)
    @php
        $subCerts = $certificates->where('subcontract_id', $sub->id);
        $paidSoFar = $subCerts->where('kind', 'progress')->sum('gross_this');
        $pct = (float) $sub->value > 0 ? min(100, round($paidSoFar / (float) $sub->value * 100)) : 0;
        $lastPct = (float) ($subCerts->where('kind', 'progress')->max('cumulative_percent') ?? 0);
    @endphp
    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <div class="flex items-start justify-between flex-wrap gap-3 mb-3">
            <div>
                <h3 class="font-semibold">{{ $sub->tr('subcontractor_name') }} <span class="tone-muted text-sm font-normal">— {{ $sub->tr('scope') }}</span></h3>
                <p class="text-xs tone-muted">{{ __('قيمة العقد') }} {{ $fmt($sub->value) }} · {{ __('ضمان') }} {{ (float) $sub->retention_rate }}%@if($sub->end_date) · {{ __('ينتهي') }} {{ $sub->end_date->format('Y-m-d') }}@endif @if($sub->phone) · <span dir="ltr">{{ $sub->phone }}</span>@endif</p>
            </div>
            <div class="text-left">
                <p class="text-xs tone-muted">{{ __('المستخلص له حتى الآن') }}</p>
                <p class="font-bold tone-text">{{ $fmt($paidSoFar) }} ({{ $pct }}%)</p>
            </div>
        </div>
        <div class="h-2 rounded-full tone-track mb-4"><div class="h-2 rounded-full tone-bar" style="width:{{ $pct }}%"></div></div>
        @if($cfSubFields->isNotEmpty())
            <dl class="flex flex-wrap gap-x-6 gap-y-1 text-xs mb-4">
                @foreach($cfSubFields as $f)
                    <div><dt class="inline tone-muted">{{ $f->getTranslatedName() }}:</dt> <dd class="inline font-semibold">{{ ($cfSubVals->get($sub->id)?->get($f->id)?->display()) ?: '—' }}</dd></div>
                @endforeach
            </dl>
        @endif

        @if($canEdit)
        <form method="POST" action="{{ route('facility.projects.subcontracts.certificates.store', [$project, $sub]) }}" class="grid grid-cols-2 md:grid-cols-4 gap-2 items-end mb-3">
            @csrf
            <div><label>{{ __('نسبة الإنجاز التراكمية %') }}</label><input type="number" step="0.5" min="{{ $lastPct }}" max="100" name="cumulative_percent" required class="w-full" placeholder="{{ $lastPct }}"></div>
            <div><label>{{ __('من تاريخ') }}</label><input type="date" name="period_from" class="w-full"></div>
            <div><label>{{ __('إلى تاريخ') }}</label><input type="date" name="period_to" class="w-full" value="{{ now()->toDateString() }}"></div>
            <div><button class="btn btn-outline-secondary w-full"><i class="fas fa-file-circle-plus me-1"></i>{{ __('مستخلص جديد') }}</button></div>
        </form>
        @endif

        @if($subCerts->isNotEmpty())
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr><th>#</th><th>{{ __('الإنجاز') }}</th><th>{{ __('قيمة الفترة') }}</th><th>{{ __('الضمان المحتجز') }}</th><th>{{ __('الصافي (قبل الضريبة)') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
                <tbody>
                    @foreach($subCerts as $c)
                        <tr>
                            <td class="whitespace-nowrap">{{ $c->kind === 'retention_release' ? __('إفراج ضمان') : __('مستخلص') }} {{ $c->number }}</td>
                            <td>{{ $c->cumulative_percent !== null ? (float) $c->cumulative_percent . '%' : '—' }}</td>
                            <td>{{ $fmt($c->gross_this, 2) }}</td>
                            <td>{{ $c->kind === 'progress' ? $fmt($c->retention_amount, 2) : '—' }}</td>
                            <td class="font-bold">{{ $fmt($c->net_amount, 2) }}</td>
                            <td><span class="px-2 py-0.5 rounded-full text-xs {{ $c->status === 'approved' ? 'tone-soft' : 'tone-outline' }}">{{ $statusLabels[$c->status] ?? $c->status }}</span></td>
                            <td>
                                @if($c->status === 'draft' && $canEdit)
                                    <form method="POST" action="{{ route('facility.projects.certificates.approve', [$project, $c]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('اعتماد مستخلص مقاول الباطن؟ بتنشأ فاتورة مورد ذمة عليك.')) }})">@csrf <button title="{{ __('اعتماد') }}"><i class="fas fa-circle-check"></i></button></form>
                                    <form method="POST" action="{{ route('facility.projects.certificates.destroy', [$project, $c]) }}">@csrf @method('DELETE') <button title="{{ __('حذف المسودة') }}"><i class="fas fa-trash"></i></button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif

        @if(($retention['subs'][$sub->id] ?? 0) > 0 && $canEdit)
            <form method="POST" action="{{ route('facility.projects.retention.release', $project) }}" class="mt-3">
                @csrf <input type="hidden" name="subcontract_id" value="{{ $sub->id }}">
                <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-unlock me-1"></i>{{ __('إفراج عن ضمانه') }} ({{ $fmt($retention['subs'][$sub->id]) }})</button>
            </form>
        @endif
    </div>
@empty
    <p class="text-sm tone-muted text-center py-6">{{ __('لا يوجد مقاولو باطن على هذا المشروع.') }}</p>
@endforelse

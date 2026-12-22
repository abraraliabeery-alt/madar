@extends('facility.layouts.app')

@section('title', __('تفاصيل المشروع #') . $project->id)

@section('content')
@php
    $t = $project->translations->firstWhere('locale', app()->getLocale()) ?? $project->translations->first();
    $stageName = fn($s) => $s?->translations->firstWhere('locale', app()->getLocale())?->name ?? $s?->translations->first()?->name ?? $s?->key;
    $currentIdx = $stages->search(fn($s) => $s->id === $project->lifecycle_stage_id);
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <a href="{{ route('facility.projects.index') }}" class="text-xs text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-right ml-1"></i>{{ __('مشاريع التنفيذ') }}</a>
            <h1 class="text-2xl font-semibold text-gray-800 mt-1">{{ $t->title ?? __('مشروع #').$project->id }}</h1>
            <p class="text-sm text-gray-500">{{ $project->category?->translations->forLocale()?->name }}@if($project->city) — {{ $project->city->name ?? '' }}@endif
                @if($project->neighborhood) — {{ $project->neighborhood->name }}@endif
                @if($project->address) — {{ $project->address }}@endif
                @php
                    $mapLink = $project->google_maps_url ?: (($project->latitude && $project->longitude) ? 'https://www.google.com/maps?q=' . $project->latitude . ',' . $project->longitude : null);
                @endphp
                @if($mapLink)
                    <a href="{{ $mapLink }}" target="_blank" rel="noopener" class="mr-2 text-xs tone-text" style="text-decoration:none"><i class="fas fa-location-dot ml-1"></i>{{ __('على الخريطة') }}</a>
                @endif
            </p>
            <p class="text-sm text-gray-500 mt-1">
                <i class="fas fa-calendar-day ml-1"></i>{{ __('تاريخ بداية المشروع') }}:
                <span class="text-gray-700">{{ $project->available_from ? $project->available_from->format('Y-m-d') : __('غير محدد') }}</span>
                @if(\App\Support\FacilityAccess::can(auth()->user(), 'contracting.projects.manage'))
                    <a href="{{ route('facility.projects.edit', $project) }}" class="mr-3 text-xs tone-text" style="text-decoration:none"><i class="fas fa-pen ml-1"></i>{{ __('تعديل المشروع') }}</a>
                @endif
            </p>
            @if(filled($t?->description))
                <p class="text-sm text-gray-600 mt-2" style="white-space:pre-line;max-width:70ch">{{ $t->description }}</p>
            @endif
            @php
                $projectAttrs = \App\Models\AttributeValue::where('entity_type', 'product')->where('entity_id', $project->id)
                    ->with(['attribute.translations', 'option'])->get()->filter(fn ($v) => $v->attribute && $v->display() !== '');
                $projectFeatures = $project->features()->with('translations')->get();
            @endphp
            @if($projectAttrs->isNotEmpty() || $projectFeatures->isNotEmpty())
                <div class="flex flex-wrap gap-2 mt-3" style="max-width:70ch">
                    @foreach($projectAttrs as $v)
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded bg-gray-100 text-xs text-gray-700">
                            <span class="text-gray-500">{{ $v->attribute->getTranslatedName(app()->getLocale()) }}:</span>
                            {{ $v->display() }}
                        </span>
                    @endforeach
                    @foreach($projectFeatures as $f)
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded bg-green-50 text-xs text-green-800"><i class="fas fa-check"></i>{{ $f->getTranslatedName(app()->getLocale()) }}</span>
                    @endforeach
                </div>
            @endif
        </div>
        @if($project->main_image)
            <img src="{{ asset($project->main_image) }}" alt="{{ $t->title ?? '' }}" class="hidden md:block rounded-lg object-cover" style="width:180px;height:120px">
        @endif
        @if($project->isStageOverdue())
            <span class="inline-flex items-center px-4 py-2 rounded-lg bg-red-100 text-red-700 text-sm font-medium">
                <i class="fas fa-exclamation-triangle ml-2"></i>{{ __('متأخر عن المدة المستهدفة — الاستحقاق') }} {{ $project->stageDueAt()->format('Y-m-d') }}
            </span>
        @endif
        @if($nextStage)
            <button onclick="document.getElementById('advanceForm').classList.toggle('hidden')" type="button" class="inline-flex items-center px-4 py-2 rounded-lg bg-amber-500 text-white text-sm font-medium hover:bg-amber-600">
                <i class="fas fa-forward ml-2"></i>
                {{ __('الانتقال إلى:') }} {{ $stageName($nextStage) }}
            </button>
        @elseif($project->isComplete())
            <span class="inline-flex items-center px-4 py-2 rounded-lg bg-green-100 text-green-800 text-sm font-medium">
                <i class="fas fa-check-circle ml-2"></i>{{ __('اكتمل المشروع') }}
            </span>
        @else
            @php $gap = $project->completionGaps(); @endphp
            <span class="inline-flex items-center px-4 py-2 rounded-lg bg-amber-50 text-amber-700 text-sm font-medium">
                <i class="fas fa-hourglass-half ml-2"></i>{{ __('بانتظار الإغلاق') }}
                @if($gap['progress'] !== null && $gap['progress'] < 100) · {{ __('الإنجاز التنفيذي') }} {{ rtrim(rtrim(number_format($gap['progress'], 1, '.', ''), '0'), '.') }}%@endif
                @if($gap['open_tasks']) · {{ $gap['open_tasks'] }} {{ __('مهمة مفتوحة') }}@endif
            </span>
        @endif
    </div>

    {{-- The success message is shown once by the layout --}}

    @if(\App\Support\FacilityAccess::can(auth()->user(), ['contracting.commercial.view', 'invoices.view']))
        @include('facility.projects._profitability')
    @endif

    {{-- إجراءات المشروع اليومية — كل نموذج يفتح والمشروع مختار مسبقا --}}
    <div class="flex flex-wrap gap-2 mb-6">
        @if(\App\Support\FacilityAccess::canOpen('facility.projects.commercial'))
        <a href="{{ route('facility.projects.commercial', $project) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg tone-solid text-sm font-semibold" style="text-decoration:none;color:var(--brand-bg) !important"><i class="fas fa-file-invoice-dollar"></i>{{ \App\Support\FacilityAccess::can(auth()->user(), 'contracting.commercial.view') ? __('التجاري والتنفيذ') : __('الجدول الزمني') }}</a>
        @endif
        @if(\App\Support\FacilityAccess::canOpen('facility.projects.site'))
        <a href="{{ route('facility.projects.site', $project) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg tone-solid text-sm font-semibold" style="text-decoration:none;color:var(--brand-bg) !important"><i class="fas fa-helmet-safety"></i>{{ __('الموقع') }}</a>
        @endif
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'contracts.edit'))
        <a href="{{ route('facility.contracts.create', ['product_id' => $project->id, 'contract_type' => 'execution']) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-file-signature tone-text"></i>{{ __('عقد لهذا المشروع') }}</a>
        @endif
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit'))
        <a href="{{ route('facility.procurement.create', ['product_id' => $project->id]) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-cart-plus tone-text"></i>{{ __('أمر شراء لهذا المشروع') }}</a>
        @endif
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'contracting.visits.manage'))
        <a href="#visits" onclick="document.getElementById('visitForm')?.classList.remove('hidden')" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-map-location-dot tone-text"></i>{{ __('جدولة زيارة') }}</a>
        @endif
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'tasks.edit'))
        <a href="{{ route('facility.tasks.create', ['product_id' => $project->id]) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-list-check tone-text"></i>{{ __('مهمة جديدة') }}</a>
        @endif
    </div>

    @include('facility.projects._tasks')
    @include('facility.projects._team')
    @if($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    @if($nextStage)
        <form id="advanceForm" method="POST" action="{{ route('facility.projects.advance', $project) }}" class="hidden mb-6 bg-white rounded-lg shadow-sm overflow-hidden">
            @csrf
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-700">{{ __('الانتقال إلى مرحلة «') }}{{ $stageName($nextStage) }}»</h3>
            </div>
            <div class="p-5 space-y-4">
                @forelse($nextStageFields as $f)
                    @php $fl = $f->translations->forLocale()?->name ?? $f->symbol ?? (__('حقل #').$f->id); @endphp
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ $fl }}@if($f->required) <span class="text-red-500">*</span>@endif</label>
                        @if($f->type === 'textarea')
                            <textarea name="stage_fields[{{ $f->id }}]" @required($f->required) aria-label="{{ $fl }}" rows="2" class="w-full rounded-lg border-gray-300 text-sm focus:border-amber-500 focus:ring-amber-500"></textarea>
                        @elseif($f->type === 'number')
                            <input type="number" step="any" name="stage_fields[{{ $f->id }}]" @required($f->required) aria-label="{{ $fl }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-amber-500 focus:ring-amber-500">
                        @elseif($f->type === 'date')
                            <input type="date" name="stage_fields[{{ $f->id }}]" @required($f->required) aria-label="{{ $fl }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-amber-500 focus:ring-amber-500">
                        @else
                            <input type="text" name="stage_fields[{{ $f->id }}]" @required($f->required) aria-label="{{ $fl }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-amber-500 focus:ring-amber-500">
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-gray-400">{{ __('لا توجد حقول إضافية لهذه المرحلة — يمكنك الانتقال مباشرة.') }}</p>
                @endforelse
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('ملاحظات الانتقال') }}</label>
                    <input type="text" name="notes" class="w-full rounded-lg border-gray-300 text-sm focus:border-amber-500 focus:ring-amber-500">
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 rounded-lg bg-amber-500 text-white text-sm font-medium hover:bg-amber-600">
                        <i class="fas fa-forward"></i>{{ __('تأكيد الانتقال') }}
                    </button>
                </div>
            </div>
        </form>
    @endif

    @if(\Illuminate\Support\Facades\Route::has('facility.project-tree.show'))
        @include('facility.project-tree._card', ['project' => $project])
    @endif

    {{-- Stage timeline --}}
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-semibold text-gray-700">{{ __('مراحل المشروع') }}</h2>
            @if($project->lifecycleStage?->sla_hours)
                <span class="text-xs {{ $project->isStageOverdue() ? 'text-red-600 font-semibold' : 'text-gray-400' }}">
                    {{ __('المدة المستهدفة:') }} {{ $project->lifecycleStage->sla_hours }} {{ __('ساعة') }}
                    @if($project->stageDueAt()) {{ __('— الاستحقاق') }} {{ $project->stageDueAt()->format('Y-m-d H:i') }}@endif
                </span>
            @endif
        </div>
        @if($stages->isEmpty())
            <p class="text-sm text-gray-400">{{ __('لا توجد مراحل معرفة لفئة هذا المشروع.') }}</p>
        @else
            <div class="flex items-center gap-0 overflow-x-auto pb-2">
                @foreach($stages as $i => $stage)
                    @php
                        $done = $currentIdx !== false && $i < $currentIdx;
                        $current = $project->lifecycle_stage_id === $stage->id;
                    @endphp
                    <div class="flex items-center shrink-0">
                        <div class="flex flex-col items-center w-28">
                            <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-semibold
                                {{ $done ? 'bg-green-500 text-white' : ($current ? 'bg-amber-500 text-white ring-4 ring-amber-100' : 'bg-gray-100 text-gray-400') }}">
                                @if($done)<i class="fas fa-check"></i>@else{{ $i + 1 }}@endif
                            </div>
                            <span class="mt-2 text-xs text-center {{ $current ? 'text-amber-700 font-semibold' : 'text-gray-500' }}">{{ $stageName($stage) }}</span>
                        </div>
                        @if(!$loop->last)
                            <div class="h-0.5 w-8 {{ $done ? 'bg-green-400' : 'bg-gray-200' }} -mt-5"></div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if(!empty($stageData))
            <div class="mt-4 border-t border-gray-100 pt-4">
                <h3 class="text-xs font-semibold text-gray-500 mb-2">{{ __('بيانات المراحل المسجلة') }}</h3>
                @php
                    $stageFieldNames = \App\Models\StageAttribute::with('translations')
                        ->whereIn('id', collect($stageData)->flatMap(fn ($v) => array_keys((array) $v))->all())
                        ->get()
                        ->mapWithKeys(fn ($a) => [$a->id => $a->translations->forLocale()?->name ?? ('#' . $a->id)]);
                @endphp
                @foreach($stageData as $sKey => $vals)
                    @if(!empty($vals))
                        <p class="text-xs text-gray-600"><span class="font-medium">{{ $stageName($stages->firstWhere('key', $sKey)) ?? $sKey }}:</span>
                            {{ collect($vals)->map(fn($v,$k) => ($stageFieldNames[$k] ?? '#'.$k).': '.$v)->implode(' · ') }}</p>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Site visits --}}
        <div id="visits" class="bg-white rounded-lg shadow-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-semibold text-gray-700">{{ __('زيارات الموقع') }}</h2>
                <button onclick="document.getElementById('visitForm').classList.toggle('hidden')" class="text-xs text-indigo-600 hover:text-indigo-800"><i class="fas fa-plus ml-1"></i>{{ __('جدولة زيارة') }}</button>
            </div>

            <form id="visitForm" method="POST" action="{{ route('facility.projects.visits.store', $project) }}" class="hidden mb-4 p-4 bg-gray-50 rounded-lg border border-gray-200 space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('المندوب') }} <span class="text-red-500">*</span></label>
                    <select name="user_id" required class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">{{ __('اختر المندوب...') }}</option>
                        @foreach($facilityUsers as $u)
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
                    <textarea name="notes" rows="2" placeholder="{{ __('تفاصيل إضافية للمندوب...') }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                </div>
                <button type="submit" class="w-full py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">
                    <i class="fas fa-calendar-check ml-1"></i>{{ __('جدولة الزيارة') }}
                </button>
            </form>

            @forelse($visits as $visit)
                <div class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0">
                    <div>
                        <p class="text-sm text-gray-800">{{ $visit->user?->name ?? '—' }}</p>
                        <p class="text-xs text-gray-400">{{ optional($visit->planned_at)->format('Y-m-d H:i') }}</p>
                    </div>
                    <span class="text-xs px-2 py-0.5 rounded-full
                        {{ $visit->status === 'completed' ? 'bg-green-100 text-green-700' : ($visit->status === 'checked_in' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500') }}">
                        {{ ['planned' => __('مجدولة'), 'checked_in' => __('في الموقع'), 'completed' => __('مكتملة'), 'cancelled' => __('ملغاة')][$visit->status] ?? $visit->status }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا زيارات مجدولة لهذا المشروع.') }}</p>
            @endforelse
        </div>

        {{-- Marketplace requests linked to this project --}}
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('طلبات التنفيذ المرتبطة') }}</h2>
            @forelse($executionRequests as $req)
                @php $rt = $req->translations->firstWhere('locale', app()->getLocale()) ?? $req->translations->first(); @endphp
                <a href="{{ route('facility.execution-requests.show', $req) }}" class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0 hover:bg-gray-50 -mx-2 px-2 rounded">
                    <div>
                        <p class="text-sm text-gray-800">{{ $rt->title ?? __('طلب #').$req->id }}</p>
                        <p class="text-xs text-gray-400">{{ trans_choice('enums.bids_count', $req->bids_count, ['count' => $req->bids_count]) }}</p>
                    </div>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">{{ __('enums.execution_request_status.'.$req->status) ?: $req->status }}</span>
                </a>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا طلبات تنفيذ مرتبطة بهذا المشروع.') }}</p>
            @endforelse
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
        {{-- Linked contracts --}}
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('العقود المرتبطة') }}</h2>
            {{-- contract values are for people who may see contracts or the commercial side --}}
            @php $seeValues = \App\Support\FacilityAccess::can(auth()->user(), ['contracts.view', 'contracting.commercial.view']); @endphp
            @forelse($project->contracts as $c)
                <div class="py-2 border-b border-gray-50 last:border-0">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-800">@if($seeValues)<a href="{{ route('facility.contracts.show', $c) }}" class="tone-text">{{ $c->contract_number ?: __('عقد #') . $c->id }}</a>@else{{ $c->contract_number ?: __('عقد #') . $c->id }}@endif</p>
                            <p class="text-xs text-gray-400">@if($seeValues){{ $c->total_amount ? number_format($c->total_amount).__(' ر.س') : '—' }}@endif @if($seeValues && $c->total_installments && ($c->contract_type !== 'execution' || $c->payment_frequency)) · {{ $c->paid_installments }}/{{ $c->total_installments }} {{ __('قسط') }}@endif</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">{{ __('enums.contract_status.'.$c->status) ?: $c->status }}</span>
                            @if(\App\Support\FacilityAccess::can(auth()->user(), 'contracting.commercial.manage'))<a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'certificates']) }}" class="text-xs tone-text">{{ __('+ مستخلص') }}</a>@endif
                        </div>
                    </div>
                    
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا عقود مرتبطة بهذا المشروع.') }}</p>
            @endforelse
        </div>

        {{-- Project cost — purchase orders --}}
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('تكلفة المشروع (المشتريات)') }}</h2>
            <div class="grid grid-cols-3 gap-3 mb-4 text-center">
                <div class="bg-gray-50 rounded-lg p-2"><p class="text-[11px] text-gray-500">{{ __('ملتزم') }}</p><p class="font-bold text-gray-800 text-sm">{{ number_format($projectCost['committed']) }}</p></div>
                <div class="bg-blue-50 rounded-lg p-2"><p class="text-[11px] text-gray-500">{{ __('مفوتر') }}</p><p class="font-bold text-blue-700 text-sm">{{ number_format($projectCost['invoiced']) }}</p></div>
                <div class="bg-green-50 rounded-lg p-2"><p class="text-[11px] text-gray-500">{{ __('مسدّد') }}</p><p class="font-bold text-green-700 text-sm">{{ number_format($projectCost['paid']) }}</p></div>
            </div>
            @forelse($purchaseOrders as $po)
                <div class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0">
                    <div>
                        <a href="{{ route('facility.procurement.show', $po) }}" class="text-sm text-indigo-600 hover:underline">{{ $po->reference }}</a>
                        <p class="text-xs text-gray-400">{{ $po->supplier_display_name ?? '—' }} · {{ number_format($po->total) }} {{ __('ر.س') }}</p>
                    </div>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ ['draft'=>__('مسودة'),'sent'=>__('مرسل'),'invoiced'=>__('مفوتر'),'completed'=>__('مكتمل'),'paid'=>__('مسدّد'),'cancelled'=>__('ملغي')][$po->status] ?? $po->status }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا أوامر شراء مرتبطة.') }}</p>
            @endforelse
        </div>

        {{-- Approvals --}}
        <div class="bg-white rounded-lg shadow-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-semibold text-gray-700">{{ __('الموافقات') }}</h2>
                <button onclick="document.getElementById('approvalForm').classList.toggle('hidden')" class="text-xs text-indigo-600 hover:text-indigo-800"><i class="fas fa-plus ml-1"></i>{{ __('طلب موافقة') }}</button>
            </div>

            <form id="approvalForm" method="POST" action="{{ route('facility.projects.approvals.store', $project) }}" class="hidden mb-4 p-4 bg-gray-50 rounded-lg border border-gray-200 space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('نوع الموافقة') }} <span class="text-red-500">*</span></label>
                    <select name="type" required class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="stage_advance">{{ __('انتقال مرحلة') }}</option>
                        <option value="contract_sign">{{ __('توقيع عقد') }}</option>
                        <option value="award">{{ __('ترسية') }}</option>
                        <option value="general">{{ __('عام') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('ملاحظات') }}</label>
                    <input type="text" name="notes" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <button type="submit" class="w-full py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">{{ __('إرسال الطلب') }}</button>
            </form>

            @forelse($project->approvals as $a)
                <div class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0">
                    <div>
                        <p class="text-sm text-gray-800">{{ ['stage_advance'=>__('انتقال مرحلة'),'contract_sign'=>__('توقيع عقد'),'award'=>__('ترسية'),'general'=>__('عام')][$a->type] ?? $a->type }}@if($a->notes) — {{ $a->notes }}@endif</p>
                        <p class="text-xs text-gray-400">{{ $a->requester?->name }} · {{ $a->created_at->format('Y-m-d') }}@if($a->decider) {{ __('· بته') }} {{ $a->decider->name }}@endif</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if($a->status === 'pending')
                            <form method="POST" action="{{ route('facility.approvals.decide', $a) }}" class="inline">
                                @csrf<input type="hidden" name="decision" value="approved">
                                <button type="submit" class="text-xs text-green-600 hover:underline">{{ __('اعتماد') }}</button>
                            </form>
                            <form method="POST" action="{{ route('facility.approvals.decide', $a) }}" class="inline">
                                @csrf<input type="hidden" name="decision" value="rejected">
                                <button type="submit" class="text-xs text-red-500 hover:underline">{{ __('رفض') }}</button>
                            </form>
                        @else
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $a->status === 'approved' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600' }}">
                                {{ $a->status === 'approved' ? __('معتمد') : __('مرفوض') }}
                            </span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا طلبات موافقة.') }}</p>
            @endforelse
        </div>

        @include('facility.projects._members')
    </div>

    {{-- Stage transition log --}}
    <div class="bg-white rounded-lg shadow-sm p-6 mt-6">
        <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('سجل المراحل') }}</h2>
        @forelse($project->statusHistory as $log)
            <div class="flex items-start gap-3 py-2 border-b border-gray-50 last:border-0">
                <div class="w-2 h-2 rounded-full mt-2" style="background: {{ $log->status?->color ?? '#9ca3af' }}"></div>
                <div class="flex-1">
                    <p class="text-sm text-gray-800">{{ $log->status?->display_name ?? '—' }}</p>
                    <p class="text-xs text-gray-400">{{ $log->notes }} {{ __('— بواسطة') }} {{ $log->user?->name ?? __('النظام') }} · {{ $log->created_at->format('Y-m-d H:i') }}</p>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-400">{{ __('لا يوجد سجل انتقالات بعد.') }}</p>
        @endforelse
    </div>
</div>
@endsection

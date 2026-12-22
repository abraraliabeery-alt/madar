{{-- مستخلصات العميل: كميات منفذة تراكمية → قيمة الفترة − الضمان المحتجز = الصافي، والاعتماد يصدر الفاتورة --}}
@php
    $effective = $boq->filter(fn ($i) => !$i->variation_order_id || $i->variationOrder?->status === 'approved');
    $cfCols = \App\Support\CustomFields::fields('client_certificate', $project->facility_id)->where('show_in_card', true)->values();
    $cfVals = \App\Support\CustomFields::valuesForMany('client_certificate', $clientCerts->pluck('id'), $project->facility_id);
    // The company's own development project: certificates certify progress, they bill no one
    $devProject = \App\Services\ContractingService::developmentProject($project->id);
@endphp

@if($devProject)
    <div class="rounded-2xl tone-soft p-4 mb-6 text-sm">
        <i class="fas fa-building ml-1"></i>{{ __('هذا مشروع تطوير عقاري للشركة نفسها، فالمستخلص هنا «شهادة إنجاز»: لا تصدر له فاتورة ولا إيراد ولا ضمان محتجز. اعتماده يحدث نسبة الإنجاز المعتمدة لسحب حساب الضمان ولإثبات إيراد الوحدات المباعة على مدى الإنجاز.') }}
        <a href="{{ route('facility.accounting.real-estate.show', $devProject) }}" class="font-bold">{{ __('مشروع التطوير') }} {{ $devProject->code }}</a>
        — {{ __('نسبة الإنجاز المعتمدة') }}: {{ (float) $devProject->certified_percent }}%
    </div>
@endif

@if($effective->isEmpty())
    <div class="rounded-2xl tone-soft p-5 mb-6 text-sm">
        <i class="fas fa-circle-info ml-1"></i>{{ __('المستخلصات تبنى على جدول الكميات. أضف البنود أولا.') }}
        <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'boq']) }}" class="font-bold">{{ __('جدول الكميات') }}</a>
    </div>
@elseif($canEdit)
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="text-sm font-semibold mb-1"><i class="fas fa-file-circle-plus ml-1 tone-text"></i>{{ $devProject ? __('شهادة إنجاز جديدة') : __('مستخلص جديد') }}</h2>
        <p class="text-xs tone-muted mb-4">{{ __('اكتب الكمية المنفذة التراكمية لكل بند (من بداية المشروع). النظام يطرح المستخلص سابقا ويحسب قيمة هذه الفترة.') }}@if(collect($advances ?? [])->sum('outstanding') > 0) {{ __('ويخصم منه حصته من الدفعة المقدمة.') }}@endif</p>
        <form method="POST" action="{{ route('facility.projects.certificates.store', $project) }}">
            @csrf
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 items-end">
                <div><label>{{ __('من تاريخ') }}</label><input type="date" name="period_from" class="w-full" value="{{ now()->startOfMonth()->toDateString() }}"></div>
                <div><label>{{ __('إلى تاريخ') }}</label><input type="date" name="period_to" class="w-full" value="{{ now()->toDateString() }}"></div>
                @if($devProject)<input type="hidden" name="retention_rate" value="0">@else
                <div><label>{{ __('نسبة الضمان المحتجز %') }}</label><input type="number" step="0.5" min="0" max="20" name="retention_rate" value="{{ optional($clientCerts->where('kind', 'progress')->first())->retention_rate ?? 10 }}" class="w-full"></div>
                @endif
                <div>
                    <label>{{ __('العقد') }}</label>
                    <select name="contract_id" class="w-full">
                        @foreach($contracts as $c)<option value="{{ $c->id }}">{{ $c->contract_number ?: ('#' . $c->id) }}</option>@endforeach
                        @if($contracts->isEmpty())<option value="">{{ __('بدون عقد') }}</option>@endif
                    </select>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr><th>{{ __('البند') }}</th><th>{{ __('كمية العقد') }}</th><th>{{ __('المستخلص سابقا') }}</th><th>{{ __('المنفذ حسب التقارير اليومية المعتمدة') }}</th><th>{{ __('المنفذ تراكميا') }}</th><th>{{ __('سعر الوحدة') }}</th></tr></thead>
                    <tbody>
                        @foreach($effective->where('quantity', '>', 0) as $item)
                            @php $prev = $certifiedQty[$item->id] ?? 0; @endphp
                            <tr>
                                <td>{{ $item->code ? $item->code . ' — ' : '' }}{{ $item->tr('description') }}</td>
                                <td>{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $unitLabels[$item->unit] ?? $item->unit }}</td>
                                <td class="tone-muted">{{ rtrim(rtrim(number_format($prev, 3), '0'), '.') ?: 0 }}</td>
                                @php $daily = (float) ($dailyQty[$item->id] ?? 0); @endphp
                                <td class="{{ $daily > $prev ? 'font-semibold' : 'tone-muted' }}">{{ rtrim(rtrim(number_format($daily, 3), '0'), '.') ?: 0 }}</td>
                                <td><input type="number" step="0.001" min="{{ $prev }}" name="qty[{{ $item->id }}]" data-daily="{{ $daily > $prev ? $daily : '' }}" placeholder="{{ rtrim(rtrim(number_format($prev, 3), '0'), '.') ?: 0 }}" style="max-width:9rem"></td>
                                <td>{{ $fmt($item->unit_rate, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4"><x-custom-fields entity="client_certificate" :facility-id="$project->facility_id" /></div>
            <div class="mt-4 flex flex-wrap gap-2">
                @if(collect($dailyQty ?? [])->filter(fn ($q, $id) => $q > ($certifiedQty[$id] ?? 0))->isNotEmpty())
                    <button type="button" class="btn btn-outline-primary" data-fill-daily onclick="this.form.querySelectorAll('input[data-daily]').forEach(function (i) { if (i.dataset.daily) { i.value = i.dataset.daily; } })"><i class="fas fa-clipboard-check me-1"></i>{{ __('تعبئة الكميات من التقارير اليومية المعتمدة') }}</button>
                @endif
                <button class="btn btn-primary"><i class="fas fa-calculator me-1"></i>{{ $devProject ? __('احتساب شهادة الإنجاز') : __('احتساب المستخلص') }}</button>
            </div>
        </form>
    </div>
@endif

<div class="flex items-center justify-between flex-wrap gap-2 mb-3">
    <h2 class="text-sm font-semibold"><i class="fas fa-list ml-1 tone-text"></i>{{ $devProject ? __('شهادات الإنجاز') : __('مستخلصات العميل') }}</h2>
    @if($retention['client'] > 0 && $canEdit && !$devProject)
        <form method="POST" action="{{ route('facility.projects.retention.release', $project) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تجهيز مستخلص الإفراج عن الضمان المحتجز؟')) }})">
            @csrf
            <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-unlock me-1"></i>{{ __('إفراج عن الضمان') }} ({{ $fmt($retention['client']) }})</button>
        </form>
    @endif
</div>
<div class="bg-white rounded-lg shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr><th>#</th>@foreach($cfCols as $col)<th>{{ $col->getTranslatedName() }}</th>@endforeach<th>{{ __('الفترة') }}</th><th>{{ __('قيمة الفترة') }}</th><th>{{ __('التراكمي') }}</th><th>{{ __('الضمان المحتجز') }}</th><th>{{ __('استرداد الدفعة المقدمة') }}</th><th>{{ __('الصافي (قبل الضريبة)') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراءات') }}</th></tr>
        </thead>
        <tbody>
            @forelse($clientCerts as $c)
                <tr>
                    <td class="whitespace-nowrap font-semibold">{{ $c->kind === 'retention_release' ? __('إفراج ضمان') : ($devProject ? __('شهادة إنجاز') : __('مستخلص')) }} {{ $c->number }}@if($devProject && $c->status === 'approved' && (float) $c->cumulative_percent > 0) <span class="text-xs tone-muted">({{ (float) $c->cumulative_percent }}%)</span>@endif</td>
                    @foreach($cfCols as $col)<td>{{ ($cfVals->get($c->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                    <td class="whitespace-nowrap text-xs">{{ optional($c->period_from)->format('Y-m-d') }}@if($c->period_to) ← {{ $c->period_to->format('Y-m-d') }}@endif</td>
                    <td>{{ $fmt($c->gross_this, 2) }}</td>
                    <td>{{ $c->kind === 'progress' ? $fmt($c->gross_to_date, 2) : '—' }}</td>
                    <td>{{ $c->kind === 'progress' ? $fmt($c->retention_amount, 2) . ' (' . (float) $c->retention_rate . '%)' : '—' }}</td>
                    <td>{{ (float) $c->advance_recovery > 0 ? $fmt($c->advance_recovery, 2) : '—' }}</td>
                    <td class="font-bold tone-text">{{ $fmt($c->net_amount, 2) }}</td>
                    <td>
                        <span class="px-2 py-0.5 rounded-full text-xs {{ $c->status === 'approved' ? 'tone-soft' : 'tone-outline' }}">{{ $statusLabels[$c->status] ?? $c->status }}</span>
                        @if($c->invoice)<a href="{{ route('facility.invoices.show', $c->invoice) }}" class="block text-xs tone-text mt-1">{{ $c->invoice->invoice_number }}</a>@endif
                    </td>
                    <td>
                        @if($c->status === 'draft' && $canEdit)
                            <form method="POST" action="{{ route('facility.projects.certificates.approve', [$project, $c]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($devProject ? __('اعتماد شهادة الإنجاز وتحديث نسبة إنجاز المشروع؟') : __('اعتماد المستخلص وإصدار فاتورته للعميل؟')) }})">
                                @csrf <button title="{{ $devProject ? __('اعتماد شهادة الإنجاز') : __('اعتماد وإصدار الفاتورة') }}"><i class="fas fa-circle-check"></i></button>
                            </form>
                            <form method="POST" action="{{ route('facility.projects.certificates.destroy', [$project, $c]) }}">
                                @csrf @method('DELETE') <button title="{{ __('حذف المسودة') }}"><i class="fas fa-trash"></i></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ 9 +$cfCols->count() }}" class="text-center tone-muted py-6">{{ __('لا توجد مستخلصات بعد.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

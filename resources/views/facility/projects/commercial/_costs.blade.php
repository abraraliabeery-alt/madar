{{-- الميزانية التقديرية لكل بند مقابل التكلفة الفعلية، والقيمة المكتسبة، والتكلفة المتوقعة عند الإنجاز، والاعتراف بالإيراد حسب نسبة الإنجاز --}}
<?php
    $t = $costs['totals'];
    $typeLabels = \App\Models\ProjectCostEntry::typeLabels();
    $canPost = \App\Support\FacilityAccess::can($me, 'accounting.edit');
    $sign = fn ($v) => ($v > 0 ? '+' : '') . $fmt($v, 2);
    $boqOptions = $costs['rows']->map(fn ($r) => $r['item']);
    $pv = $recognition['preview'];
?>

<div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-6">
    @foreach([
        ['label' => __('الميزانية التقديرية'), 'value' => $fmt($t['bac']), 'sub' => $t['bac'] > 0 ? __('ربح مخطط') . ' ' . $fmt($t['budget_margin']) : __('لا توجد ميزانية بعد'), 'alert' => $t['bac'] <= 0],
        ['label' => __('التكلفة الفعلية حتى الآن'), 'value' => $fmt($t['ac']), 'sub' => $t['unallocated_total'] > 0 ? __('غير موزعة على البنود') . ' ' . $fmt($t['unallocated_total']) : __('كلها موزعة على البنود'), 'alert' => false],
        ['label' => __('قيمة المنجز بسعر الميزانية'), 'value' => $fmt($t['ev']), 'sub' => $t['progress'] !== null ? __('إنجاز') . ' ' . $t['progress'] . '%' : '—', 'alert' => false],
        ['label' => __('الانحراف عن الميزانية'), 'value' => $t['bac'] > 0 ? $sign($t['variance']) : '—', 'sub' => $t['bac'] > 0 && $t['cpi'] ? __('كل ريال صرف أنجز') . ' ' . $t['cpi'] . ' ' . __('ريال من الميزانية') : '—', 'alert' => $t['bac'] > 0 && $t['variance'] < 0],
        ['label' => __('التكلفة المتوقعة عند الإنجاز'), 'value' => $t['eac'] !== null ? $fmt($t['eac']) : '—', 'sub' => __('الفعلي + المتبقي بسعر الميزانية'), 'alert' => $t['eac'] !== null && $t['eac'] > $t['bac'] + 0.01],
        ['label' => __('الربح المتوقع'), 'value' => $t['margin'] !== null ? $fmt($t['margin']) : '—', 'sub' => $t['margin'] !== null && $t['contract_value'] > 0 ? round($t['margin'] / $t['contract_value'] * 100, 1) . '% ' . __('من قيمة العقد') . ' ' . $fmt($t['contract_value']) : '', 'alert' => $t['margin'] !== null && $t['margin'] < 0],
    ] as $k)
        <div class="p-4 rounded-2xl border" style="border-color:{{ $k['alert'] ? 'var(--brand-brown)' : 'var(--brand-border)' }}">
            <p class="text-xs tone-muted">{{ $k['label'] }}</p>
            <p class="text-lg font-bold {{ $k['alert'] ? 'tone-text' : 'tone-fg' }}" dir="ltr" style="text-align:start">@if($k['alert'])<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $k['value'] }}</p>
            <p class="text-[11px] tone-muted">{{ $k['sub'] }}</p>
        </div>
    @endforeach
</div>

@if($t['items_over'] > 0)
    <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm"><i class="fas fa-triangle-exclamation ml-1"></i>{{ $t['items_over'] }} {{ __('بند تكلفته الفعلية أعلى من قيمة المنجز منه بسعر الميزانية — راجعها في الجدول تحت.') }}</div>
@endif

{{-- Budget vs actual per BOQ line --}}
<div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
    <div class="p-4 pb-0">
        <h2 class="text-sm font-semibold"><i class="fas fa-scale-unbalanced ml-1 tone-text"></i>{{ __('المخطط مقابل الفعلي لكل بند') }}</h2>
        <p class="text-xs tone-muted">{{ __('نسبة الإنجاز من الكميات المقاسة في المستخلصات. الانحراف = قيمة المنجز بسعر الميزانية − التكلفة الفعلية (السالب يعني تجاوز).') }}</p>
    </div>
    <table class="w-full text-sm">
        <thead>
            <tr>
                <th>{{ __('الرقم') }}</th>
                <th>{{ __('البند') }}</th>
                <th>{{ __('قيمة البند في العقد') }}</th>
                <th>{{ __('الميزانية') }}</th>
                <th>{{ __('الإنجاز') }}</th>
                <th>{{ __('المنجز بسعر الميزانية') }}</th>
                <th>{{ __('الفعلي') }}</th>
                <th>{{ __('الانحراف') }}</th>
                <th>{{ __('المتوقع عند الإنجاز') }}</th>
                <th>{{ __('ربح البند المتوقع') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($costs['rows'] as $r)
                <tr @if($r['over']) style="background:color-mix(in srgb, var(--brand-brown) 7%, transparent)" @endif>
                    <td class="whitespace-nowrap">{{ $r['item']->code ?: '—' }}</td>
                    <td>
                        {{ \Illuminate\Support\Str::limit($r['item']->tr('description'), 70) }}
                        @if($r['ac'] > 0 || $r['bac'] > 0)
                            <span class="block text-[11px] tone-muted">
                                @foreach(\App\Services\ProjectCostService::TYPES as $ty)
                                    @if($r['budget'][$ty] > 0 || $r['actual'][$ty] > 0){{ $typeLabels[$ty] }}: {{ $fmt($r['actual'][$ty]) }}/{{ $fmt($r['budget'][$ty]) }} · @endif
                                @endforeach
                            </span>
                        @endif
                    </td>
                    <td>{{ $fmt($r['value'], 2) }}</td>
                    <td>{{ $r['bac'] > 0 ? $fmt($r['bac'], 2) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ $r['progress'] }}%
                        <div class="h-1.5 rounded-full tone-track mt-1" style="min-width:4rem"><div class="h-1.5 rounded-full tone-bar" style="width:{{ min(100, $r['progress']) }}%"></div></div>
                    </td>
                    <td>{{ $fmt($r['ev'], 2) }}</td>
                    <td class="font-semibold">{{ $fmt($r['ac'], 2) }}</td>
                    <td class="{{ $r['variance'] < 0 ? 'tone-text font-semibold' : '' }}" dir="ltr">{{ $r['bac'] > 0 ? $sign($r['variance']) : '—' }}</td>
                    <td>{{ $r['bac'] > 0 ? $fmt($r['eac'], 2) : '—' }}</td>
                    <td class="{{ $r['margin'] < 0 ? 'tone-text font-semibold' : '' }}" dir="ltr">{{ $r['bac'] > 0 ? $sign($r['margin']) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center tone-muted py-6">{{ __('أضف بنود جدول الكميات أولا') }}</td></tr>
            @endforelse
        </tbody>
        @if($costs['rows']->isNotEmpty())
        <tfoot>
            @if($t['unallocated_total'] != 0)
            <tr class="tone-muted">
                <td></td>
                <td colspan="5">{{ __('تكلفة لم توزع على البنود') }}:
                    @foreach(\App\Services\ProjectCostService::TYPES as $ty)@if($t['unallocated'][$ty] != 0) {{ $typeLabels[$ty] }} {{ $fmt($t['unallocated'][$ty]) }} ·@endif @endforeach
                </td>
                <td>{{ $fmt($t['unallocated_total'], 2) }}</td>
                <td colspan="3"></td>
            </tr>
            @endif
            <tr class="font-bold">
                <td></td>
                <td>{{ __('الإجمالي') }}</td>
                <td>{{ $fmt($t['value'], 2) }}</td>
                <td>{{ $fmt($t['bac'], 2) }}</td>
                <td>{{ $t['progress'] !== null ? $t['progress'] . '%' : '—' }}</td>
                <td>{{ $fmt($t['ev'], 2) }}</td>
                <td>{{ $fmt($t['ac'], 2) }}</td>
                <td dir="ltr">{{ $sign($t['variance']) }}</td>
                <td>{{ $t['eac'] !== null ? $fmt($t['eac'], 2) : '—' }}</td>
                <td dir="ltr">{{ $t['margin'] !== null ? $sign($t['margin']) : '—' }}</td>
            </tr>
        </tfoot>
        @endif
    </table>
</div>

@if($canEdit && $costs['rows']->isNotEmpty())
{{-- Budget entry --}}
<details class="bg-white rounded-lg shadow-sm p-5 mb-6" @if($t['bac'] <= 0) open @endif>
    <summary class="text-sm font-semibold cursor-pointer"><i class="fas fa-pen-to-square ml-1 tone-text"></i>{{ __('إدخال الميزانية التقديرية للبنود') }}</summary>
    <form method="POST" action="{{ route('facility.projects.budgets.save', $project) }}" class="mt-4">
        @csrf
        <div class="flex flex-wrap gap-4 mb-3 text-sm">
            <label class="inline-flex items-center gap-2"><input type="radio" name="mode" value="amount" checked> {{ __('أدخل المبلغ الإجمالي لكل نوع تكلفة') }}</label>
            <label class="inline-flex items-center gap-2"><input type="radio" name="mode" value="unit"> {{ __('أدخل تكلفة الوحدة (تضرب في كمية البند)') }}</label>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm" data-no-unify>
            <thead><tr>
                <th class="text-right p-2">{{ __('البند') }}</th>
                <th class="text-right p-2">{{ __('الكمية') }}</th>
                @foreach(\App\Services\ProjectCostService::TYPES as $ty)<th class="text-right p-2">{{ $typeLabels[$ty] }}</th>@endforeach
            </tr></thead>
            <tbody>
                @foreach($costs['rows'] as $r)
                    <tr class="border-t">
                        <td class="p-2">{{ $r['item']->code }} {{ \Illuminate\Support\Str::limit($r['item']->tr('description'), 45) }}</td>
                        <td class="p-2 whitespace-nowrap">{{ rtrim(rtrim(number_format((float) $r['item']->quantity, 3), '0'), '.') }} {{ $unitLabels[$r['item']->unit] ?? $r['item']->unit }}</td>
                        @foreach(\App\Services\ProjectCostService::TYPES as $ty)
                            <td class="p-1"><input type="number" step="0.01" min="0" name="budget[{{ $r['item']->id }}][{{ $ty }}]" value="{{ $r['budget'][$ty] ?: '' }}" class="w-full" style="min-width:6.5rem"></td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        <button class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>{{ __('حفظ الميزانية') }}</button>
    </form>
</details>

{{-- Record a cost / allocate one --}}
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-1"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('تسجيل تكلفة على المشروع') }}</h2>
    <p class="text-xs tone-muted mb-4">{{ __('"تكلفة جديدة" تزيد تكلفة المشروع (مثل إيجار معدة أو مصروف موقع) وتنزل قيدها إذا اخترت جهة الدفع. "توزيع" يحمل تكلفة محسوبة أصلا (مشتريات، حضور، مقاول باطن) على بند معين بدون ما يكررها.') }}</p>
    <form method="POST" action="{{ route('facility.projects.costs.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        @csrf
        <div><label>{{ __('النوع') }}</label>
            <select name="kind" class="w-full">
                <option value="direct">{{ __('تكلفة جديدة') }}</option>
                <option value="allocation">{{ __('توزيع على بند') }}</option>
            </select>
        </div>
        <div><label>{{ __('نوع التكلفة') }}</label>
            <select name="cost_type" class="w-full">@foreach($typeLabels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </div>
        <div class="col-span-2"><label>{{ __('البند') }}</label>
            <select name="boq_item_id" class="w-full">
                <option value="">{{ __('— على المشروع كامل —') }}</option>
                @foreach($boqOptions as $bi)<option value="{{ $bi->id }}">{{ $bi->code }} — {{ \Illuminate\Support\Str::limit($bi->tr('description'), 60) }}</option>@endforeach
            </select>
        </div>
        <div class="col-span-2 md:col-span-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('الوصف'), 'requiredFirst' => true, 'placeholder' => __('مثال: إيجار رافعة أسبوع')]]])</div>
        <div><label>{{ __('التاريخ') }}</label><input type="date" name="entry_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="w-full"></div>
        <div><label>{{ __('المبلغ (بدون ضريبة)') }}</label><input type="number" step="0.01" min="0.01" name="amount" required class="w-full"></div>
        <div><label>{{ __('الكمية (اختياري)') }}</label><input type="number" step="0.001" min="0" name="quantity" class="w-full"></div>
        <div><label>{{ __('دفعت من') }}</label>
            <select name="paid_from" class="w-full">
                <option value="">{{ __('بدون قيد (مسجلة من قبل)') }}</option>
                <option value="1100">{{ __('الصندوق (1100)') }}</option>
                <option value="1200">{{ __('البنك (1200)') }}</option>
                <option value="2100">{{ __('آجل على مورد (2100)') }}</option>
            </select>
        </div>
        <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('تسجيل') }}</button></div>
    </form>
</div>
@endif

@if($costEntries->isNotEmpty())
<div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
    <div class="p-4 pb-0"><h2 class="text-sm font-semibold"><i class="fas fa-list ml-1 tone-text"></i>{{ __('التكاليف المسجلة والتوزيعات') }}</h2></div>
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الوصف') }}</th><th>{{ __('النوع') }}</th><th>{{ __('البند') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('القيد') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
        <tbody>
            @foreach($costEntries as $ce)
                <tr>
                    <td class="whitespace-nowrap">{{ $ce->entry_date->format('Y-m-d') }}</td>
                    <td>{{ $ce->tr('description') }}</td>
                    <td>{{ $typeLabels[$ce->cost_type] ?? $ce->cost_type }} <span class="tone-muted text-xs">· {{ $ce->kind === 'allocation' ? __('توزيع') : __('تكلفة جديدة') }}</span></td>
                    <td>{{ $ce->boqItem ? $ce->boqItem->code . ' ' . \Illuminate\Support\Str::limit($ce->boqItem->tr('description'), 30) : '—' }}</td>
                    <td class="font-semibold">{{ $fmt($ce->amount, 2) }}</td>
                    <td class="text-xs">{{ $ce->paid_from ? __('مقيدة على') . ' ' . $ce->paid_from : '—' }}</td>
                    <td>
                        @if($canEdit && !$ce->source_type)
                        <form method="POST" action="{{ route('facility.projects.costs.destroy', [$project, $ce]) }}" onsubmit="return confirm(@js(__('تحذف التكلفة وتعكس قيدها؟')))">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

@if($canEdit && $purchaseLines->isNotEmpty())
{{-- Tag purchase lines to BOQ lines --}}
<details class="bg-white rounded-lg shadow-sm p-5 mb-6" @if($purchaseLines->whereNull('boq_item_id')->isNotEmpty()) open @endif>
    <summary class="text-sm font-semibold cursor-pointer"><i class="fas fa-link ml-1 tone-text"></i>{{ __('ربط بنود المشتريات بجدول الكميات') }}
        <span class="tone-muted text-xs">({{ $purchaseLines->whereNull('boq_item_id')->count() }} {{ __('غير مربوط') }})</span></summary>
    <form method="POST" action="{{ route('facility.projects.costs.tag-purchases', $project) }}" class="mt-4">
        @csrf
        <div class="overflow-x-auto">
        <table class="w-full text-sm" data-no-unify>
            <thead><tr><th class="text-right p-2">{{ __('أمر الشراء') }}</th><th class="text-right p-2">{{ __('الصنف') }}</th><th class="text-right p-2">{{ __('المبلغ') }}</th><th class="text-right p-2">{{ __('بند جدول الكميات') }}</th></tr></thead>
            <tbody>
                @foreach($purchaseLines as $pl)
                    <tr class="border-t">
                        <td class="p-2 whitespace-nowrap">{{ $pl->purchaseOrder?->reference }}</td>
                        <td class="p-2">{{ $pl->description }} <span class="tone-muted text-xs">{{ rtrim(rtrim(number_format((float) $pl->quantity, 3), '0'), '.') }} {{ $pl->unit }}</span></td>
                        <td class="p-2">{{ $fmt($pl->total, 2) }}</td>
                        <td class="p-1">
                            <select name="lines[{{ $pl->id }}]" class="w-full">
                                <option value="">{{ __('— غير مربوط —') }}</option>
                                @foreach($boqOptions as $bi)<option value="{{ $bi->id }}" @selected($pl->boq_item_id == $bi->id)>{{ $bi->code }} — {{ \Illuminate\Support\Str::limit($bi->tr('description'), 50) }}</option>@endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        <button class="btn btn-outline-secondary mt-3"><i class="fas fa-link me-1"></i>{{ __('حفظ الربط') }}</button>
    </form>
</details>
@endif

{{-- Revenue by percentage of completion --}}
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-1"><i class="fas fa-chart-line ml-1 tone-text"></i>{{ __('الاعتراف بالإيراد حسب نسبة الإنجاز') }}</h2>
    <p class="text-xs tone-muted mb-4">
        @if($pv['method'] === 'cost')
            {{ __('الطريقة: التكلفة الفعلية ÷ التكلفة المتوقعة عند الإنجاز (معيار IFRS 15 طريقة المدخلات).') }}
        @else
            {{ __('الطريقة: الأعمال المعتمدة في المستخلصات ÷ قيمة العقد — أدخل الميزانية التقديرية لتصير على أساس التكلفة.') }}
        @endif
    </p>
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
        @foreach([
            [__('نسبة الإنجاز'), number_format((float) $pv['percent'], 1) . '%'],
            [__('الإيراد المكتسب حتى الآن'), $fmt($pv['earned_to_date'], 2)],
            [__('المفوتر حتى الآن'), $fmt($pv['billed_to_date'], 2)],
            [$pv['position'] >= 0 ? __('أعمال منفذة لم تفوتر (أصل)') : __('فواتير تتجاوز المنفذ (التزام)'), $fmt(abs($pv['position']), 2)],
            [__('مخصص خسارة متوقعة'), $fmt($pv['loss_provision'], 2)],
        ] as [$l, $v])
            <div class="p-3 rounded-xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ $l }}</p><p class="font-bold">{{ $v }}</p></div>
        @endforeach
    </div>
    @if($canPost)
    <form method="POST" action="{{ route('facility.projects.recognition.store', $project) }}" class="flex flex-wrap items-end gap-3">
        @csrf
        <div><label>{{ __('حتى تاريخ') }}</label><input type="date" name="as_of_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="w-full"></div>
        @if($t['bac'] > 0)
        <div><label>{{ __('طريقة قياس الإنجاز') }}</label>
            <select name="method" class="w-full">
                <option value="cost">{{ __('التكلفة الفعلية ÷ المتوقعة') }}</option>
                <option value="survey">{{ __('الأعمال المعتمدة في المستخلصات') }}</option>
            </select>
        </div>
        @endif
        <button class="btn btn-primary" onclick="return confirm(@js(__('ينزل قيد تسوية الإيراد ويعكس القيد السابق لهذا المشروع. تكمل؟')))"><i class="fas fa-file-signature me-1"></i>{{ __('ترحيل قيد الاعتراف') }}</button>
    </form>
    @endif
    @if($recognition['history']->isNotEmpty())
        <table class="w-full text-sm mt-4">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('الإنجاز') }}</th><th>{{ __('المكتسب') }}</th><th>{{ __('المفوتر') }}</th><th>{{ __('الفرق') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
                @foreach($recognition['history'] as $h)
                    <tr>
                        <td>{{ $h->as_of_date->format('Y-m-d') }}</td>
                        <td>{{ $h->method === 'cost' ? __('التكلفة') : __('المستخلصات') }}</td>
                        <td>{{ number_format((float) $h->percent, 1) }}%</td>
                        <td>{{ $fmt($h->earned_to_date, 2) }}</td>
                        <td>{{ $fmt($h->billed_to_date, 2) }}</td>
                        <td dir="ltr">{{ $sign((float) $h->position) }}</td>
                        <td>{{ $h->status === 'posted' ? __('الساري') : __('مستبدل') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

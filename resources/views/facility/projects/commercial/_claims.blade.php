{{-- المطالبات وتمديد المدة، غرامات التأخير، وجدول الإفراج عن المحتجز --}}
@php
    $claimStatus = ['draft' => __('مسودة'), 'submitted' => __('مقدمة'), 'approved' => __('معتمدة'), 'partial' => __('معتمدة جزئيا'), 'rejected' => __('مرفوضة'), 'withdrawn' => __('مسحوبة')];
    $claimTypes = ['time' => __('تمديد مدة'), 'cost' => __('تعويض مالي'), 'both' => __('مدة ومبلغ')];
    $milestones = ['provisional_handover' => __('الاستلام الابتدائي'), 'final_handover' => __('الاستلام النهائي'), 'custom' => __('موعد آخر')];
    $subName = fn ($s) => $s ? \Illuminate\Support\Str::limit($s->tr('subcontractor_name'), 40) : __('العميل');
    $clientTerm = $delayTerms->first(fn ($t) => $t['term']->party === 'client');
    $contractEnd = $contracts->first()?->end_date;
@endphp

{{-- Completion date and extensions of time --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
    @php $baseEnd = $clientTerm['term']->completion_date ?? ($contractEnd ? \Carbon\Carbon::parse($contractEnd) : null); @endphp
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('تاريخ الإنجاز التعاقدي') }}</p><p class="text-xl font-bold">{{ $baseEnd?->format('Y-m-d') ?? '—' }}</p></div>
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('تمديدات المدة المعتمدة') }}</p><p class="text-xl font-bold">{{ $eotClient }} {{ __('يوم') }}</p></div>
    <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('تاريخ الإنجاز بعد التمديد') }}</p><p class="text-xl font-bold">{{ $baseEnd ? $baseEnd->copy()->addDays($eotClient)->format('Y-m-d') : '—' }}</p></div>
    <div class="p-4 rounded-2xl border" style="border-color:{{ ($clientTerm['calc']['delay_days'] ?? 0) > 0 ? 'var(--brand-brown)' : 'var(--brand-border)' }}"><p class="text-xs tone-muted">{{ __('غرامة التأخير المتوقعة علينا') }}</p><p class="text-xl font-bold {{ ($clientTerm['calc']['delay_days'] ?? 0) > 0 ? 'tone-text' : '' }}">{{ $clientTerm ? $fmt($clientTerm['calc']['amount'], 2) : '—' }}</p><p class="text-[11px] tone-muted">{{ $clientTerm ? $clientTerm['calc']['delay_days'] . ' ' . __('يوم تأخير') : __('حدد شروط الغرامة تحت') }}</p></div>
</div>

{{-- Claims --}}
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="font-semibold mb-3"><i class="fas fa-scale-balanced ml-1 tone-text"></i>{{ __('المطالبات وتمديد المدة') }}</h2>
    @if($canEdit)
    <details class="mb-4">
        <summary class="cursor-pointer tone-text text-sm font-semibold">{{ __('مطالبة جديدة') }}</summary>
        <form method="POST" action="{{ route('facility.projects.claims.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-2 mt-3">
            @csrf
            <div><label>{{ __('الطرف') }}</label><select name="party" class="w-full" onchange="this.form.subcontract_id.disabled=this.value!=='subcontractor'"><option value="client">{{ __('مطالبتنا على العميل') }}</option>@if($claimSubs->isNotEmpty())<option value="subcontractor">{{ __('مطالبة مقاول باطن علينا') }}</option>@endif</select></div>
            <div><label>{{ __('مقاول الباطن') }}</label><select name="subcontract_id" class="w-full" disabled>@foreach($claimSubs as $s)<option value="{{ $s->id }}">{{ $subName($s) }}</option>@endforeach</select></div>
            <div><label>{{ __('النوع') }}</label><select name="type" class="w-full">@foreach($claimTypes as $k => $l)<option value="{{ $k }}" @selected($k === 'both')>{{ $l }}</option>@endforeach</select></div>
            <div><label>{{ __('تاريخ الحدث') }}</label><input type="date" name="event_date" class="w-full"></div>
            <div class="col-span-2 md:col-span-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true, 'placeholder' => __('مثال: تأخر تسليم الموقع من المالك')], ['key' => 'description', 'label' => __('التفاصيل'), 'type' => 'textarea', 'rows' => 2], ['key' => 'basis', 'label' => __('السند التعاقدي'), 'placeholder' => __('رقم البند أو المراسلة')]]])</div>
            <div><label>{{ __('الأيام المطالب بها') }}</label><input type="number" min="0" name="claimed_days" class="w-full"></div>
            <div><label>{{ __('المبلغ المطالب به') }}</label><input type="number" step="0.01" min="0" name="claimed_amount" class="w-full"></div>
            <div><label>{{ __('تاريخ التقديم') }}</label><input type="date" name="submitted_date" class="w-full" max="{{ today()->toDateString() }}"></div>
            <div><button class="btn btn-primary">{{ __('تسجيل') }}</button></div>
        </form>
    </details>
    @endif
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الطرف') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المطالب') }}</th><th>{{ __('المعتمد') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
        <tbody>
        @forelse($claims as $c)
            <tr>
                <td>{{ $c->ref }}</td>
                <td class="text-xs">{{ $c->party === 'client' ? __('على العميل') : $subName($c->subcontract) }}</td>
                <td>{{ $c->tr('title') }}@if($c->tr('basis'))<p class="text-[11px] tone-muted">{{ $c->tr('basis') }}</p>@endif @if($c->tr('decision_notes'))<p class="text-[11px]">{{ __('القرار') }}: {{ $c->tr('decision_notes') }}</p>@endif</td>
                <td class="text-xs">{{ $claimTypes[$c->type] ?? $c->type }}</td>
                <td class="text-xs">@if($c->claimed_days){{ $c->claimed_days }} {{ __('يوم') }}<br>@endif @if((float) $c->claimed_amount){{ $fmt($c->claimed_amount, 2) }}@endif</td>
                <td class="text-xs">@if($c->approved_days){{ $c->approved_days }} {{ __('يوم') }}<br>@endif @if((float) $c->approved_amount){{ $fmt($c->approved_amount, 2) }}@endif @if($c->variationOrder)<p class="text-[11px] tone-muted">{{ __('أمر تغيير') }} {{ $c->variationOrder->number }}</p>@endif</td>
                <td class="text-xs {{ in_array($c->status, ['draft', 'submitted']) ? 'tone-text font-semibold' : '' }}">{{ $claimStatus[$c->status] ?? $c->status }}</td>
                <td>
                    @if($canEdit && !$c->is_decided)
                        @if($c->status === 'draft')
                            <form method="POST" action="{{ route('facility.projects.claims.decide', [$project, $c]) }}" class="mb-1">@csrf<input type="hidden" name="decision" value="submitted"><button class="btn btn-sm btn-outline-primary">{{ __('تقديم') }}</button></form>
                        @endif
                        <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('القرار') }}</summary>
                            <form method="POST" action="{{ route('facility.projects.claims.decide', [$project, $c]) }}" class="grid gap-1 mt-1" style="min-width:14rem">@csrf
                                <select name="decision"><option value="approved">{{ __('اعتماد (كلي أو جزئي)') }}</option><option value="rejected">{{ __('رفض') }}</option><option value="withdrawn">{{ __('سحب') }}</option></select>
                                @if($c->type !== 'cost')<input type="number" min="0" max="{{ $c->claimed_days }}" name="approved_days" value="{{ $c->claimed_days }}" placeholder="{{ __('الأيام المعتمدة') }}">@endif
                                @if($c->type !== 'time')<input type="number" step="0.01" min="0" max="{{ $c->claimed_amount }}" name="approved_amount" value="{{ $c->claimed_amount }}" placeholder="{{ __('المبلغ المعتمد') }}">@endif
                                <input name="decision_notes" placeholder="{{ __('ملاحظات القرار') }}">
                                <button class="btn btn-sm btn-primary">{{ __('حفظ القرار') }}</button>
                            </form>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center tone-muted py-4">{{ __('لا توجد مطالبات') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <p class="text-[11px] tone-muted mt-2">{{ __('مطالبتنا المعتمدة بمبلغ تصير أمر تغيير معتمد يفوتر في المستخلصات ويزيد قيمة العقد، والأيام المعتمدة تمدد تاريخ الإنجاز. مطالبة مقاول الباطن المعتمدة تزيد قيمة عقده.') }}</p>
</div>

{{-- Delay penalties --}}
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="font-semibold mb-3"><i class="fas fa-hourglass-end ml-1 tone-text"></i>{{ __('غرامات التأخير') }}</h2>
    <div class="overflow-x-auto mb-3">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('على') }}</th><th>{{ __('الإنجاز التعاقدي') }}</th><th>{{ __('التمديد') }}</th><th>{{ __('بعد التمديد') }}</th><th>{{ __('أيام التأخير') }}</th><th>{{ __('الغرامة اليومية') }}</th><th>{{ __('الحد الأقصى') }}</th><th>{{ __('الغرامة حتى اليوم') }}</th><th>{{ __('المرحل') }}</th><th></th></tr></thead>
        <tbody>
        @forelse($delayTerms as ['term' => $t, 'calc' => $p])
            <tr>
                <td>{{ $t->party === 'client' ? __('علينا (من العميل)') : $subName($t->subcontract) }}</td>
                <td>{{ $t->completion_date->format('Y-m-d') }}@if($t->actual_completion_date)<p class="text-[11px] tone-muted">{{ __('الإنجاز الفعلي') }} {{ $t->actual_completion_date->format('Y-m-d') }}</p>@endif</td>
                <td>{{ $p['eot_days'] }}</td><td>{{ $p['extended_date']->format('Y-m-d') }}</td>
                <td class="{{ $p['delay_days'] > 0 ? 'tone-text font-semibold' : '' }}">{{ $p['delay_days'] }}</td>
                <td>{{ $fmt($p['daily'], 2) }}</td><td>{{ $fmt($p['cap'], 2) }}</td>
                <td class="{{ $p['amount'] > 0 ? 'font-semibold' : '' }}">{{ $fmt($p['amount'], 2) }}@if($p['capped'])<p class="text-[11px] tone-text">{{ __('وصل الحد الأقصى') }}</p>@endif</td>
                <td>{{ $fmt($p['posted'], 2) }}</td>
                <td>@if($canEdit && abs($p['to_post']) >= 0.01)
                    <form method="POST" action="{{ route('facility.projects.delay.apply', [$project, $t]) }}" onsubmit="return confirm(@js(__('ينزل قيد بفرق الغرامة. تكمل؟')))">@csrf<input type="hidden" name="as_of_date" value="{{ today()->toDateString() }}"><button class="btn btn-sm btn-outline-primary">{{ __('ترحيل') }} {{ $fmt($p['to_post'], 2) }}</button></form>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center tone-muted py-4">{{ __('لا توجد شروط غرامة محددة') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($canEdit)
    <details>
        <summary class="cursor-pointer tone-text text-sm font-semibold">{{ __('شروط غرامة التأخير') }}</summary>
        <form method="POST" action="{{ route('facility.projects.delay.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-2 mt-3">
            @csrf
            <div><label>{{ __('على') }}</label><select name="party" class="w-full" onchange="this.form.subcontract_id.disabled=this.value!=='subcontractor'"><option value="client">{{ __('عقدنا مع العميل') }}</option>@if($claimSubs->isNotEmpty())<option value="subcontractor">{{ __('مقاول باطن') }}</option>@endif</select></div>
            <div><label>{{ __('مقاول الباطن') }}</label><select name="subcontract_id" class="w-full" disabled>@foreach($claimSubs as $s)<option value="{{ $s->id }}">{{ $subName($s) }}</option>@endforeach</select></div>
            <div><label>{{ __('تاريخ الإنجاز التعاقدي') }}</label><input type="date" name="completion_date" value="{{ $baseEnd?->toDateString() }}" class="w-full" required></div>
            <div><label>{{ __('الإنجاز الفعلي (إن وجد)') }}</label><input type="date" name="actual_completion_date" class="w-full"></div>
            <div><label>{{ __('طريقة الغرامة') }}</label><select name="rate_type" class="w-full"><option value="percent">{{ __('نسبة من قيمة العقد لكل يوم') }}</option><option value="amount">{{ __('مبلغ ثابت لكل يوم') }}</option></select></div>
            <div><label>{{ __('القيمة') }}</label><input type="number" step="0.0001" min="0" name="rate" class="w-full" required placeholder="0.1"></div>
            <div><label>{{ __('الحد الأقصى % من العقد') }}</label><input type="number" step="0.01" min="0" max="100" name="cap_percent" value="10" class="w-full"></div>
            <div><label>{{ __('قيمة الأساس (اختياري)') }}</label><input type="number" step="0.01" min="0" name="base_amount" class="w-full" placeholder="{{ __('قيمة العقد بعد التغييرات') }}"></div>
            <div><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
        <p class="text-[11px] tone-muted mt-2">{{ __('الغرامة تحسب من تاريخ الإنجاز بعد إضافة التمديدات المعتمدة. غرامة العميل علينا: مدين غرامات تأخير / دائن ذمم العملاء. غرامتنا على مقاول الباطن: مدين ذمته / دائن تكلفة مقاولي الباطن.') }}</p>
    </details>
    @endif
</div>

{{-- Retention release schedule --}}
<div class="bg-white rounded-lg shadow-sm p-5">
    <h2 class="font-semibold mb-3"><i class="fas fa-lock-open ml-1 tone-text"></i>{{ __('جدول الإفراج عن المحتجز') }}</h2>
    <div class="grid md:grid-cols-2 gap-4">
    @foreach($retentionPlans as $r)
        <div class="p-3 rounded-lg border" style="border-color:var(--brand-border)">
            <div class="flex justify-between mb-2">
                <p class="font-semibold">{{ $r['party'] === 'client' ? __('محتجز لدى العميل') : __('محتجز لمقاول باطن') . ': ' . $subName($r['sub']) }}</p>
                <p class="text-xs tone-muted">{{ __('المحتجز') }} {{ $fmt($r['total'], 2) }} · {{ __('المتبقي') }} <strong>{{ $fmt($r['held'], 2) }}</strong></p>
            </div>
            <table class="w-full text-sm">
                @forelse($r['plans'] as $pl)
                    <tr>
                        <td>{{ $milestones[$pl->milestone] ?? $pl->milestone }}</td><td>{{ rtrim(rtrim((string) $pl->percent, '0'), '.') }}%</td>
                        <td class="text-xs {{ $pl->status === 'planned' && $pl->due_date && $pl->due_date->lte(today()) ? 'tone-text font-semibold' : '' }}">{{ $pl->due_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="text-xs">{{ $pl->status === 'released' ? __('مفرج عنه') . ($pl->certificate ? ' (' . $fmt($pl->certificate->net_amount, 2) . ($pl->certificate->status === 'draft' ? ' — ' . __('بانتظار الاعتماد') : '') . ')' : '') : __('مخطط') }}</td>
                        <td class="whitespace-nowrap">@if($canEdit && $pl->status === 'planned')
                            <form method="POST" action="{{ route('facility.projects.retention-plans.release', [$project, $pl]) }}" class="inline">@csrf<button class="btn btn-sm btn-outline-primary" @disabled($r['held'] <= 0)>{{ __('إفراج') }}</button></form>
                            <form method="POST" action="{{ route('facility.projects.retention-plans.destroy', [$project, $pl]) }}" class="inline">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button></form>
                        @endif</td>
                    </tr>
                @empty
                    <tr><td class="text-xs tone-muted">{{ __('لا يوجد جدول إفراج — الشائع 50% عند الاستلام الابتدائي و50% عند النهائي') }}</td></tr>
                @endforelse
            </table>
            @if($canEdit && $r['plans']->sum('percent') < 100)
            <form method="POST" action="{{ route('facility.projects.retention-plans.store', $project) }}" class="grid grid-cols-4 gap-1 mt-2">@csrf
                <input type="hidden" name="party" value="{{ $r['party'] }}">@if($r['sub'])<input type="hidden" name="subcontract_id" value="{{ $r['sub']->id }}">@endif
                <select name="milestone" class="col-span-2">@foreach($milestones as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                <input type="number" step="0.01" min="1" max="{{ 100 - $r['plans']->sum('percent') }}" name="percent" value="{{ 100 - $r['plans']->sum('percent') >= 50 ? 50 : 100 - $r['plans']->sum('percent') }}" required>
                <input type="date" name="due_date">
                <button class="btn btn-sm btn-outline-primary col-span-4">{{ __('إضافة مرحلة') }}</button>
            </form>
            @endif
        </div>
    @endforeach
    </div>
    <p class="text-[11px] tone-muted mt-2">{{ __('الإفراج يجهز مستخلص إفراج بنسبة المرحلة من المحتجز (والمرحلة الأخيرة تفرج عن الباقي)، ويصدر قيده وفاتورته عند اعتماده من تبويب المستخلصات أو مقاولي الباطن.') }}</p>
</div>

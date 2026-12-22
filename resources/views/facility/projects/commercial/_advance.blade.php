{{-- الدفعة المقدمة (التزام يسترد من المستخلصات) + ضمانات المشروع البنكية --}}
@php
    $gTypes = \App\Models\BankGuarantee::typeLabels();
    $gStatus = \App\Models\BankGuarantee::statusLabels();
    $canGuarantees = \App\Support\FacilityAccess::canOpen('facility.guarantees.index');
    $canIssueAdvance = \App\Support\FacilityAccess::can($me, 'invoices.edit');
@endphp

<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-1"><i class="fas fa-hand-holding-dollar ml-1 tone-text"></i>{{ __('الدفعة المقدمة') }}</h2>
    <p class="text-xs tone-muted mb-4">{{ __('تفوتر عند بداية العقد بضريبتها، وتسجل التزاما على الشركة (دفعات مقدمة من العملاء) لا إيرادا، ثم يخصم من كل مستخلص نسبتها حتى تسترد كاملة ويتحول المسترد إلى إيراد.') }}</p>

    @forelse($contracts->where('contract_type', 'execution') as $c)
        @php
            $a = $advances[$c->id] ?? null;
            $advGuarantee = $guarantees->where('contract_id', $c->id)->where('type', 'advance_payment')->where('status', 'active')->first();
            $perf = $guarantees->where('contract_id', $c->id)->where('type', 'performance')->where('status', 'active')->first();
            $pct = $a && $a['invoiced'] > 0 ? min(100, round($a['recovered'] / $a['invoiced'] * 100)) : 0;
        @endphp
        <div class="rounded-xl border p-4 mb-3" style="border-color:var(--brand-border)">
            <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
                <p class="font-semibold">{{ __('العقد') }} {{ $c->contract_number ?: ('#' . $c->id) }} <span class="text-xs tone-muted">· {{ __('قيمة العقد') }} {{ $fmt($c->total_amount, 2) }}</span></p>
                @if(!$a || $a['agreed'] <= 0)
                    @if(\App\Support\FacilityAccess::canOpen('facility.contracts.edit'))
                        <a href="{{ route('facility.contracts.edit', $c) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-pen me-1"></i>{{ __('أضف شروط الدفعة المقدمة') }}</a>
                    @endif
                @elseif($a['agreed'] - $a['invoiced'] > 0.004 && $canIssueAdvance)
                    <form method="POST" action="{{ route('facility.projects.advance-invoice', [$project, $c]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إصدار فاتورة الدفعة المقدمة للعميل مع الضريبة؟') . ($advGuarantee ? '' : ' ' . __('تنبيه: لا يوجد ضمان دفعة مقدمة ساري على هذا العقد.'))) }})">
                        @csrf
                        <button class="btn btn-primary btn-sm"><i class="fas fa-file-invoice me-1"></i>{{ __('إصدار فاتورة الدفعة المقدمة') }} ({{ $fmt($a['agreed'] - $a['invoiced'], 2) }})</button>
                    </form>
                @endif
            </div>

            @if($a && $a['agreed'] > 0)
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                    <div><p class="text-xs tone-muted">{{ __('المتفق عليها') }}</p><p class="font-bold">{{ $fmt($a['agreed'], 2) }}</p><p class="text-[11px] tone-muted">@if($c->advance_rate){{ (float) $c->advance_rate }}% @endif @if($c->advance_cap)· {{ __('سقف') }} {{ $fmt($c->advance_cap) }}@endif</p></div>
                    <div><p class="text-xs tone-muted">{{ __('المفوتر (قبل الضريبة)') }}</p><p class="font-bold">{{ $fmt($a['invoiced'], 2) }}</p>@if($a['draft_invoice'])<p class="text-[11px] tone-muted">{{ __('مسودة') }}: {{ $a['draft_invoice']->invoice_number }}</p>@endif</div>
                    <div><p class="text-xs tone-muted">{{ __('المستلم من العميل') }}</p><p class="font-bold">{{ $fmt($a['paid'], 2) }}</p><p class="text-[11px] tone-muted">{{ __('شامل الضريبة') }}</p></div>
                    <div><p class="text-xs tone-muted">{{ __('المسترد من المستخلصات') }}</p><p class="font-bold">{{ $fmt($a['recovered'], 2) }}</p><p class="text-[11px] tone-muted">{{ __('نسبة الاسترداد') }} {{ round($a['rate'], 2) }}%@if($a['pending'] > 0) · {{ __('بانتظار الاعتماد') }} {{ $fmt($a['pending'], 2) }}@endif</p></div>
                    <div><p class="text-xs tone-muted">{{ __('المتبقي للاسترداد') }}</p><p class="font-bold tone-text">{{ $fmt($a['outstanding'], 2) }}</p></div>
                </div>
                <div class="mt-3 h-2 rounded-full overflow-hidden" style="background:var(--brand-border)" data-no-unify>
                    <div class="h-2" style="width:{{ $pct }}%;background:var(--brand-brown)"></div>
                </div>
                <p class="text-[11px] tone-muted mt-1">{{ $pct }}% {{ __('من الدفعة المقدمة مسترد') }}</p>

                @if(!$advGuarantee)
                    <p class="text-xs mt-3 tone-text"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('لا يوجد ضمان دفعة مقدمة ساري على هذا العقد. الجهات الحكومية تصرف الدفعة مقابل ضمان بنكي بنفس قيمتها.') }}
                        @if($canGuarantees)<a href="{{ route('facility.guarantees.index', ['new_type' => 'advance_payment', 'contract_id' => $c->id]) }}#new" class="font-bold">{{ __('سجل الضمان') }}</a>@endif
                    </p>
                @elseif($a['outstanding'] + 0.004 < (float) $advGuarantee->amount && $a['invoiced'] > 0)
                    <p class="text-xs mt-3 tone-muted"><i class="fas fa-circle-info ml-1"></i>{{ __('ضمان الدفعة المقدمة') }} {{ $fmt($advGuarantee->amount, 2) }} {{ __('أعلى من المتبقي للاسترداد — يمكنك طلب تخفيضه من البنك إلى') }} {{ $fmt($a['outstanding'], 2) }}@if($a['outstanding'] <= 0.004) {{ __('أو الإفراج عنه') }}@endif.</p>
                @endif
            @endif

            @if(!$perf)
                <p class="text-xs mt-2 tone-muted"><i class="fas fa-circle-info ml-1"></i>{{ __('لا يوجد ضمان نهائي ساري على هذا العقد (عادة 5% من قيمة العقد).') }}
                    @if($canGuarantees)<a href="{{ route('facility.guarantees.index', ['new_type' => 'performance', 'contract_id' => $c->id]) }}#new" class="font-bold">{{ __('سجل الضمان النهائي') }}</a>@endif
                </p>
            @endif
        </div>
    @empty
        <p class="text-sm tone-muted">{{ __('لا يوجد عقد تنفيذ على هذا المشروع بعد.') }}</p>
    @endforelse
</div>

<div class="flex items-center justify-between flex-wrap gap-2 mb-3">
    <h2 class="text-sm font-semibold"><i class="fas fa-shield-halved ml-1 tone-text"></i>{{ __('الضمانات البنكية للمشروع') }}</h2>
    @if($canGuarantees)
        <a href="{{ route('facility.guarantees.index', ['product_id' => $project->id, 'status' => 'all']) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-up-right-from-square me-1"></i>{{ __('سجل الضمانات') }}</a>
    @endif
</div>
<div class="bg-white rounded-lg shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('النوع') }}</th><th>{{ __('البنك') }}</th><th>{{ __('رقم الضمان') }}</th><th>{{ __('القيمة') }}</th><th>{{ __('تاريخ الانتهاء') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
        <tbody>
            @forelse($guarantees as $g)
                @php $st = $g->display_status; $d = $g->days_left; @endphp
                <tr>
                    <td class="whitespace-nowrap font-semibold">{{ $gTypes[$g->type] ?? $g->type }}</td>
                    <td>{{ $g->tr('bank_name') }}</td>
                    <td>{{ $g->guarantee_number ?: '—' }}</td>
                    <td>{{ $fmt($g->amount, 2) }}@if($g->rate) <span class="text-xs tone-muted">({{ (float) $g->rate }}%)</span>@endif</td>
                    <td class="whitespace-nowrap">{{ optional($g->expiry_date)->format('Y-m-d') ?: '—' }}
                        @if($d !== null && $d >= 0 && $d <= 30)<span class="block text-xs tone-text"><i class="fas fa-clock ml-1"></i>{{ __('باقي') }} {{ $d }} {{ __('يوم') }}</span>@endif
                    </td>
                    <td><span class="px-2 py-0.5 rounded-full text-xs {{ in_array($st, ['active'], true) ? 'tone-soft' : ($st === 'expired' || $st === 'claimed' ? 'tone-alert' : 'tone-outline') }}">{{ $gStatus[$st] ?? $st }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center tone-muted py-6">{{ __('لا توجد ضمانات مسجلة على هذا المشروع.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

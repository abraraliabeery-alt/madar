@extends('facility.layouts.app')

@php
    $fmt = fn ($v, $d = 0) => number_format((float) $v, $d);
    $types = \App\Models\BankGuarantee::typeLabels();
    $statusLabels = \App\Models\BankGuarantee::statusLabels();
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'guarantees.edit');
    $status = request('status', 'open');
    $here = url()->full();
    $ptitle = fn ($p) => $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? ('#' . $p->id)) : null;
@endphp

@section('title', __('الضمانات البنكية'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('الضمانات البنكية') }}</h1>
            <p class="text-sm">{{ __('خطابات الضمان الابتدائية والنهائية وضمانات الدفعة المقدمة: قيمتها وتواريخها، وتنبيه قبل انتهائها، والإفراج عنها.') }}</p>
        </div>
        @if($canEdit)
            <a href="#new" class="btn btn-primary" onclick="document.getElementById('new').open = true"><i class="fas fa-plus me-1"></i>{{ __('تسجيل ضمان') }}</a>
        @endif
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
        @foreach([
            ['label' => __('ضمانات سارية'), 'value' => $summary['active_count'], 'sub' => $fmt($summary['active_amount']) . ' ' . __('ر.س'), 'alert' => false],
            ['label' => __('تنتهي خلال 30 يوم'), 'value' => $summary['expiring'], 'sub' => __('مددها أو أفرج عنها'), 'alert' => $summary['expiring'] > 0],
            ['label' => __('منتهية ولم يفرج عنها'), 'value' => $summary['expired'], 'sub' => __('استرجع الأصل من الجهة'), 'alert' => $summary['expired'] > 0],
            ['label' => __('غطاء نقدي محجوز'), 'value' => $fmt($summary['margin_held']), 'sub' => __('يرجع للحساب عند الإفراج'), 'alert' => false],
        ] as $k)
            <div class="p-4 rounded-2xl border" style="border-color:{{ $k['alert'] ? 'var(--brand-brown)' : 'var(--brand-border)' }}">
                <p class="text-xs tone-muted">{{ $k['label'] }}</p>
                <p class="text-xl font-bold {{ $k['alert'] ? 'tone-text' : 'tone-fg' }}">@if($k['alert'])<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $k['value'] }}</p>
                <p class="text-[11px] tone-muted">{{ $k['sub'] }}</p>
            </div>
        @endforeach
    </div>

    @if($canEdit)
    <details id="new" class="bg-white rounded-lg shadow-sm p-5 mb-6" @if($prefill['type'] || $errors->any()) open @endif>
        <summary class="text-sm font-semibold cursor-pointer"><i class="fas fa-file-shield ml-1 tone-text"></i>{{ __('تسجيل ضمان جديد') }}</summary>
        <form method="POST" action="{{ route('facility.guarantees.store') }}" class="mt-4" id="guarantee-form">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label>{{ __('نوع الضمان') }} *</label>
                    <select name="type" id="g_type" class="w-full" required>
                        @foreach($types as $k => $label)
                            <option value="{{ $k }}" data-rate="{{ \App\Models\BankGuarantee::DEFAULT_RATES[$k] }}" @selected(old('type', $prefill['type']) === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'bank_name', 'label' => __('البنك المصدر'), 'requiredFirst' => true, 'placeholder' => __('مثال: مصرف الراجحي')], ['key' => 'beneficiary', 'label' => __('الجهة المستفيدة'), 'placeholder' => __('مثال: وزارة الشؤون البلدية')], ['key' => 'subject', 'label' => __('موضوع الضمان'), 'placeholder' => __('اسم المنافسة أو المشروع كما في الخطاب')], ['key' => 'notes', 'label' => __('ملاحظات'), 'type' => 'textarea', 'rows' => 2]]])</div>
                <div><label>{{ __('رقم الضمان') }}</label><input name="guarantee_number" class="w-full" value="{{ old('guarantee_number') }}"></div>

                <div>
                    <label>{{ __('العقد') }}</label>
                    <select name="contract_id" class="w-full">
                        <option value="">{{ __('بدون — منافسة لم ترس بعد') }}</option>
                        @foreach($contracts as $c)<option value="{{ $c->id }}" @selected((int) old('contract_id', $prefill['contract_id']) === $c->id)>{{ $c->contract_number ?: ('#' . $c->id) }} — {{ $fmt($c->total_amount) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label>{{ __('المشروع') }}</label>
                    <select name="product_id" class="w-full">
                        <option value="">—</option>
                        @foreach($projects as $p)<option value="{{ $p->id }}" @selected((int) old('product_id', $prefill['product_id']) === $p->id)>{{ $ptitle($p) }}</option>@endforeach
                    </select>
                </div>
                <div><label>{{ __('رقم المنافسة (اعتماد)') }}</label><input name="tender_reference" class="w-full" value="{{ old('tender_reference') }}"></div>

                <div><label>{{ __('القيمة الأساس (العرض / العقد / الدفعة)') }}</label><input type="number" step="0.01" min="0" name="base_amount" id="g_base" class="w-full" value="{{ old('base_amount', $prefill['base'] ?? null) }}"></div>
                <div><label>{{ __('النسبة %') }}</label><input type="number" step="0.01" min="0" max="100" name="rate" id="g_rate" class="w-full" value="{{ old('rate', $prefill['rate'] ?? null) }}"></div>
                <div><label>{{ __('قيمة الضمان') }} *</label><input type="number" step="0.01" min="0.01" name="amount" id="g_amount" class="w-full" required value="{{ old('amount', $prefill['amount'] ?? null) }}"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label>{{ __('تاريخ الإصدار') }}</label><input type="date" name="issue_date" class="w-full" value="{{ old('issue_date', now()->toDateString()) }}"></div>
                    <div><label>{{ __('تاريخ الانتهاء') }}</label><input type="date" name="expiry_date" class="w-full" value="{{ old('expiry_date') }}"></div>
                </div>

                <div><label>{{ __('غطاء نقدي محجوز لدى البنك') }}</label><input type="number" step="0.01" min="0" name="cash_margin" class="w-full" value="{{ old('cash_margin', 0) }}"></div>
                <div><label>{{ __('عمولة البنك') }}</label><input type="number" step="0.01" min="0" name="commission" class="w-full" value="{{ old('commission', 0) }}"></div>
            </div>
            <p class="text-xs tone-muted mt-3">{{ __('المعتاد: الابتدائي 1%–2% من قيمة العرض ويبقى ساري لمدة سريان العروض، النهائي 5% من قيمة العقد حتى الاستلام النهائي، وضمان الدفعة المقدمة بقيمتها ويخفض كلما استردت. الغطاء النقدي والعمولة يقيدان على حساب البنك.') }}</p>
            <div class="mt-4"><x-custom-fields entity="bank_guarantee" :facility-id="auth()->user()->facilities()->first()?->id" /></div>
            <div class="mt-4"><button class="btn btn-primary"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ الضمان') }}</button></div>
        </form>
    </details>
    @endif

    <div class="flex flex-wrap gap-2 mb-4" data-no-unify>
        @foreach(['open' => __('السارية'), 'expiring' => __('تنتهي قريبا'), 'released' => __('المفرج عنها'), 'claimed' => __('المسيلة'), 'all' => __('الكل')] as $k => $label)
            <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" class="inline-flex items-center px-4 py-2 rounded-full text-sm font-semibold {{ $status === $k ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $status === $k ? 'color:var(--brand-bg) !important' : '' }}">{{ $label }}</a>
        @endforeach
        <form method="GET" class="inline-flex gap-2 ms-auto">
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="type" onchange="this.form.submit()">
                <option value="">{{ __('كل الأنواع') }}</option>
                @foreach($types as $k => $label)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>@endforeach
            </select>
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr><th>{{ __('النوع') }}</th><th>{{ __('البنك / رقم الضمان') }}</th><th>{{ __('المستفيد / الموضوع') }}</th><th>{{ __('العقد / المشروع') }}</th><th>{{ __('القيمة') }}</th><th>{{ __('الإصدار ← الانتهاء') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراءات') }}</th></tr>
            </thead>
            <tbody>
                @forelse($guarantees as $g)
                    @php $st = $g->display_status; $d = $g->days_left; $adv = $advanceLeft[$g->id] ?? null; @endphp
                    <tr>
                        <td class="whitespace-nowrap font-semibold">{{ $types[$g->type] ?? $g->type }}</td>
                        <td>{{ $g->tr('bank_name') }}<span class="block text-xs tone-muted">{{ $g->guarantee_number ?: '—' }}</span></td>
                        <td>{{ $g->tr('beneficiary') ?: '—' }}@if($g->tr('subject'))<span class="block text-xs tone-muted">{{ $g->tr('subject') }}</span>@endif @if($g->tender_reference)<span class="block text-xs tone-muted">{{ __('منافسة') }} {{ $g->tender_reference }}</span>@endif</td>
                        <td>
                            @if($g->contract){{ $g->contract->contract_number ?: ('#' . $g->contract_id) }}@endif
                            @if($g->project)<a class="block text-xs tone-text" href="{{ route('facility.projects.commercial', [$g->project, 'tab' => 'advance']) }}">{{ $ptitle($g->project) }}</a>@endif
                            @if(!$g->contract && !$g->project)—@endif
                        </td>
                        <td class="whitespace-nowrap">{{ $fmt($g->amount, 2) }}@if($g->rate)<span class="block text-xs tone-muted">{{ (float) $g->rate }}% {{ __('من') }} {{ $fmt($g->base_amount) }}</span>@endif
                            @if($adv)<span class="block text-xs tone-muted">{{ __('المتبقي من الدفعة') }} {{ $fmt($adv['outstanding'], 2) }}</span>@endif
                            @if((float) $g->cash_margin > 0)<span class="block text-xs tone-muted">{{ __('غطاء') }} {{ $fmt($g->cash_margin, 2) }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap text-xs">{{ optional($g->issue_date)->format('Y-m-d') ?: '—' }} ← {{ optional($g->expiry_date)->format('Y-m-d') ?: __('مفتوح') }}
                            @if($d !== null && $d >= 0 && $d <= 30)<span class="block tone-text font-semibold"><i class="fas fa-clock ml-1"></i>{{ __('باقي') }} {{ $d }} {{ __('يوم') }}</span>@endif
                            @if($d !== null && $d < 0)<span class="block tone-text font-semibold"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('منتهي منذ') }} {{ abs($d) }} {{ __('يوم') }}</span>@endif
                        </td>
                        <td><span class="px-2 py-0.5 rounded-full text-xs {{ $st === 'active' ? 'tone-soft' : ($st === 'expired' || $st === 'claimed' ? 'tone-alert' : 'tone-outline') }}">{{ $statusLabels[$st] ?? $st }}</span>
                            @if($g->released_at)<span class="block text-xs tone-muted">{{ $g->released_at->format('Y-m-d') }}</span>@endif
                            @if($g->claimed_at)<span class="block text-xs tone-muted">{{ $g->claimed_at->format('Y-m-d') }}</span>@endif
                        </td>
                        <td>
                            @if($canEdit && $g->status === 'active')
                                <details class="relative" data-no-unify>
                                    <summary class="cursor-pointer list-none" title="{{ __('الإجراءات') }}"><i class="fas fa-ellipsis"></i></summary>
                                    <div class="absolute z-10 mt-1 bg-white rounded-lg shadow-lg p-3 space-y-3 text-xs" style="min-width:16rem;inset-inline-end:0">
                                        <form method="POST" action="{{ route('facility.guarantees.extend', $g) }}" class="space-y-1">
                                            @csrf <input type="hidden" name="return_to" value="{{ $here }}">
                                            <p class="font-semibold">{{ __('تمديد') }}</p>
                                            <input type="date" name="expiry_date" required class="w-full" value="{{ optional($g->expiry_date)->addMonths(3)->toDateString() }}">
                                            <input type="number" step="0.01" min="0" name="commission" class="w-full" placeholder="{{ __('عمولة التمديد (اختياري)') }}">
                                            <button class="btn btn-outline-secondary btn-sm w-full">{{ __('تمديد الضمان') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('facility.guarantees.reduce', $g) }}" class="space-y-1">
                                            @csrf <input type="hidden" name="return_to" value="{{ $here }}">
                                            <p class="font-semibold">{{ __('تخفيض القيمة') }}</p>
                                            <input type="number" step="0.01" min="0.01" name="amount" required class="w-full" value="{{ $adv && $adv['outstanding'] > 0 && $adv['outstanding'] < (float) $g->amount ? $adv['outstanding'] : '' }}" placeholder="{{ __('القيمة الجديدة') }}">
                                            <button class="btn btn-outline-secondary btn-sm w-full">{{ __('تخفيض') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('facility.guarantees.release', $g) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تسجيل الإفراج عن الضمان واستلام الأصل؟')) }})">
                                            @csrf <input type="hidden" name="return_to" value="{{ $here }}">
                                            @if($adv && $adv['outstanding'] > 0)<input type="hidden" name="force" value="1">@endif
                                            <button class="btn btn-primary btn-sm w-full"><i class="fas fa-unlock me-1"></i>{{ __('إفراج') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('facility.guarantees.claim', $g) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تسجيل تسييل الضمان من الجهة المستفيدة؟ يقيد كامل المبلغ خسارة ومستحقا للبنك.')) }})">
                                            @csrf <input type="hidden" name="return_to" value="{{ $here }}">
                                            <button class="btn btn-outline-secondary btn-sm w-full"><i class="fas fa-triangle-exclamation me-1"></i>{{ __('تسييل') }}</button>
                                        </form>
                                        @if((float) $g->cash_margin == 0 && (float) $g->commission == 0)
                                            <form method="POST" action="{{ route('facility.guarantees.destroy', $g) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف الضمان المسجل بالخطأ؟')) }})">
                                                @csrf @method('DELETE') <input type="hidden" name="return_to" value="{{ $here }}">
                                                <button class="btn btn-outline-secondary btn-sm w-full"><i class="fas fa-trash me-1"></i>{{ __('حذف') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center tone-muted py-6">{{ __('لا توجد ضمانات في هذا العرض.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $guarantees->links() }}</div>
</div>

<script>
(function () {
    const type = document.getElementById('g_type'), base = document.getElementById('g_base'), rate = document.getElementById('g_rate'), amount = document.getElementById('g_amount');
    if (!type) return;
    const calc = () => { const b = parseFloat(base.value), r = parseFloat(rate.value); if (b > 0 && r > 0) amount.value = (Math.round(b * r) / 100).toFixed(2); };
    type.addEventListener('change', () => { const r = type.selectedOptions[0].dataset.rate; if (r) rate.value = r; calc(); });
    base.addEventListener('input', calc); rate.addEventListener('input', calc);
})();
</script>
@endsection

@extends('facility.layouts.app')

@section('title', __('سندات القبض والصرف'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $accName = fn ($a) => $a ? $a->account_code . ' — ' . ($a->account_name ?: $a->account_name_ar) : '—';
    $methods = ['cash' => __('نقدا'), 'bank_transfer' => __('تحويل بنكي'), 'check' => __('شيك'), 'card' => __('بطاقة')];
    $formKind = old('kind', $kind ?: 'receipt');
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('سندات القبض والصرف') }}</h1>
            <p class="text-sm">{{ __('كل سند برقم تسلسلي ما يتكرر ولا ينقص، ويسجل قيده تلقائيا. الإلغاء يعكس القيد ويبقي الرقم.') }}</p>
        </div>
        @if($unvouchered > 0)
            <form method="POST" action="{{ route('facility.accounting.vouchers.backfill') }}">
                @csrf
                <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-receipt me-1"></i>{{ __('إصدار سندات للدفعات المؤكدة') }} ({{ $unvouchered }})</button>
            </form>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <div class="flex gap-2 mb-4" data-no-unify>
            @foreach(['receipt' => ['fa-arrow-down', __('سند قبض')], 'payment' => ['fa-arrow-up', __('سند صرف')]] as $k => [$ic, $lb])
                <button type="button" data-kind="{{ $k }}" class="voucher-kind inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ $formKind === $k ? 'tone-solid' : 'tone-outline' }}"><i class="fas {{ $ic }}"></i>{{ $lb }}</button>
            @endforeach
        </div>
        <form method="POST" action="{{ route('facility.accounting.vouchers.store') }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            <input type="hidden" name="kind" id="voucherKind" value="{{ $formKind }}">
            @if($bills->isNotEmpty())
                <div class="col-span-2 md:col-span-4" id="billRow" @if($formKind !== 'payment') hidden @endif>
                    <label for="voucherBill">{{ __('سداد فاتورة مستخلص مقاول باطن (اختياري)') }}</label>
                    <select id="voucherBill" name="invoice_id" class="w-full" @disabled($formKind !== 'payment')>
                        <option value="">{{ __('صرف عام بدون تسوية فاتورة') }}</option>
                        @foreach($bills as $bill)
                            <option value="{{ $bill->id }}" data-balance="{{ $bill->remaining_amount }}" @selected(old('invoice_id') == $bill->id)>{{ $bill->invoice_number }} · {{ __('المتبقي') }} {{ $fmt($bill->remaining_amount) }} {{ __('ر.س') }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="expected_balance" id="billBalance">
                    <small id="billHint" hidden>{{ __('يحدد المشروع وحساب ذمم الموردين تلقائيا. أدخل كامل الرصيد أو جزءا منه. لا تكرر صرف مبلغ مسجل سابقا بسند عام.') }}</small>
                </div>
            @endif
            @error('invoice_id')<div class="col-span-2 text-danger">{{ $message }}</div>@enderror
            <div class="col-span-2 md:col-span-4"><label id="partyLabel">{{ $formKind === 'receipt' ? __('استلمنا من') : __('صرفنا إلى') }}</label>@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'party_name', 'label' => __('الاسم'), 'requiredFirst' => true], ['key' => 'description', 'label' => __('البيان'), 'placeholder' => __('مثال: دفعة مقدمة لمشروع الفيلا')]]])</div>
            <div><label>{{ __('المبلغ') }}</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required class="w-full"></div>
            <div><label>{{ __('التاريخ') }}</label><input type="date" name="voucher_date" value="{{ old('voucher_date', now()->toDateString()) }}" required class="w-full"></div>
            <div>
                <label>{{ __('طريقة الدفع') }}</label>
                <select name="method" class="w-full">@foreach($methods as $m => $l)<option value="{{ $m }}" @selected(old('method') === $m)>{{ $l }}</option>@endforeach</select>
            </div>
            <div><label>{{ __('رقم الشيك / الحوالة') }}</label><input name="reference" value="{{ old('reference') }}" class="w-full"></div>
            <div>
                <label>{{ __('الصندوق / البنك') }}</label>
                <select name="cash_account_id" required class="w-full">@foreach($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('cash_account_id') == $a->id)>{{ $accName($a) }}</option>@endforeach</select>
            </div>
            <div>
                <label id="counterLabel">{{ $formKind === 'receipt' ? __('مقابل (الحساب الدائن)') : __('مقابل (الحساب المدين)') }}</label>
                <select name="counter_account_id" required class="w-full">@foreach($counterAccounts as $a)<option value="{{ $a->id }}" @selected(old('counter_account_id') == $a->id)>{{ $accName($a) }}</option>@endforeach</select>
            </div>
            
            <div>
                <label>{{ __('المشروع (اختياري)') }}</label>
                <select name="product_id" class="w-full"><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? ('#' . $p->id) }}</option>@endforeach</select>
            </div>
            <div><button class="btn btn-primary w-full"><i class="fas fa-check me-1"></i>{{ __('إصدار السند') }}</button></div>
        </form>
    </div>

    <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
        <div class="flex gap-2" data-no-unify>
            @foreach(['' => __('الكل'), 'receipt' => __('القبض'), 'payment' => __('الصرف')] as $k => $lb)
                <a href="{{ route('facility.accounting.vouchers.index', array_filter(['kind' => $k, 'q' => request('q')])) }}" class="px-3 py-1.5 rounded-full text-xs font-semibold {{ ($kind ?? '') === $k ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ ($kind ?? '') === $k ? 'color:var(--brand-bg) !important' : '' }}">{{ $lb }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex gap-2">
            @if($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('رقم السند أو الاسم') }}">
            <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-magnifying-glass"></i></button>
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الطرف') }}</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
            <tbody>
                @forelse($vouchers as $v)
                    <tr class="{{ $v->status === 'void' ? 'opacity-50' : '' }}">
                        <td class="whitespace-nowrap font-semibold"><i class="fas {{ $v->kind === 'receipt' ? 'fa-arrow-down' : 'fa-arrow-up' }} tone-text ml-1"></i>{{ $v->number }}</td>
                        <td class="whitespace-nowrap">{{ $v->voucher_date->format('Y-m-d') }}</td>
                        <td>{{ $v->tr('party_name') }}</td>
                        <td class="text-xs">{{ $v->tr('description') }}</td>
                        <td class="font-bold whitespace-nowrap">{{ $fmt($v->amount) }}</td>
                        <td><span class="px-2 py-0.5 rounded-full text-xs {{ $v->status === 'void' ? 'tone-outline' : 'tone-soft' }}">{{ $v->status === 'void' ? __('ملغى') : __('مرحل') }}</span></td>
                        <td>
                            <a href="{{ route('facility.accounting.vouchers.show', $v) }}" title="{{ __('عرض وطباعة') }}"><i class="fas fa-print"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center tone-muted py-6">{{ __('لا توجد سندات بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $vouchers->links() }}</div>
</div>

<script>
function syncVoucherBill() {
    const bill = document.getElementById('voucherBill');
    if (!bill) return;
    const payment = document.getElementById('voucherKind').value === 'payment';
    document.getElementById('billRow').hidden = !payment;
    bill.disabled = !payment;
    const balance = payment && bill.value ? bill.selectedOptions[0].dataset.balance : '';
    document.getElementById('billBalance').value = balance;
    document.getElementById('billHint').hidden = !balance;
    const amount = bill.form.elements.amount;
    if (balance) amount.max = balance;
    else amount.removeAttribute('max');
    ['counter_account_id', 'product_id'].forEach(function (key) {
        const field = bill.form.elements[key];
        field.disabled = !!balance;
        field.parentElement.hidden = !!balance;
    });
}
document.getElementById('voucherBill')?.addEventListener('change', syncVoucherBill);
syncVoucherBill();
document.querySelectorAll('.voucher-kind').forEach(function (b) {
    b.addEventListener('click', function () {
        var k = b.dataset.kind;
        document.getElementById('voucherKind').value = k;
        syncVoucherBill();
        document.querySelectorAll('.voucher-kind').forEach(function (x) { x.classList.toggle('tone-solid', x === b); x.classList.toggle('tone-outline', x !== b); });
        document.getElementById('partyLabel').textContent = k === 'receipt' ? {{ \Illuminate\Support\Js::from(__('استلمنا من')) }} : {{ \Illuminate\Support\Js::from(__('صرفنا إلى')) }};
        document.getElementById('counterLabel').textContent = k === 'receipt' ? {{ \Illuminate\Support\Js::from(__('مقابل (الحساب الدائن)')) }} : {{ \Illuminate\Support\Js::from(__('مقابل (الحساب المدين)')) }};
    });
});
</script>
@endsection

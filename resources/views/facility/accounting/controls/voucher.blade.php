@extends('facility.layouts.app')

@section('title', $voucher->number)

@php
    $methods = ['cash' => __('نقدا'), 'bank_transfer' => __('تحويل بنكي'), 'check' => __('شيك'), 'card' => __('بطاقة')];
    $isReceipt = $voucher->kind === 'receipt';
    $ft = $facility->translations?->firstWhere('locale', app()->getLocale()) ?? $facility->translations?->first();
    $projectTitle = $voucher->project ? (($voucher->project->translations->firstWhere('locale', app()->getLocale()) ?? $voucher->project->translations->first())?->title) : null;
@endphp

@section('content')
<style>
    @media print {
        body * { visibility: hidden; }
        #voucherSheet, #voucherSheet * { visibility: visible; }
        #voucherSheet { position: absolute; inset: 0 0 auto 0; box-shadow: none !important; border: 0 !important; }
    }
</style>
<div class="container mx-auto px-4 py-6" style="max-width:56rem">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
        <a href="{{ route('facility.accounting.vouchers.index') }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ __('سندات القبض والصرف') }}</a>
        <div class="flex gap-2">
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="fas fa-print me-1"></i>{{ __('طباعة') }}</button>
            @if($voucher->status !== 'void' && (!$voucher->payment_id || ($voucher->counter_account_id && $voucher->invoice_id && \App\Support\FacilityAccess::can(auth()->user(), 'payments.edit'))))
                <form method="POST" action="{{ route('facility.accounting.vouchers.void', $voucher) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إلغاء السند؟ بينعكس قيده ويبقى رقمه في التسلسل.')) }})">
                    @csrf <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-ban me-1"></i>{{ __('إلغاء السند') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div id="voucherSheet" class="bg-white rounded-2xl border p-8 relative" style="border-color:var(--brand-border)">
        @if($voucher->status === 'void')
            <div class="absolute inset-0 flex items-center justify-center pointer-events-none"><span class="text-6xl font-black tone-text" style="opacity:.12;transform:rotate(-20deg)">{{ __('ملغى') }}</span></div>
        @endif
        <div class="flex items-start justify-between gap-4 pb-5 mb-6 border-b" style="border-color:var(--brand-border)">
            <div>
                <p class="text-lg font-bold">{{ $ft->name ?? $facility->name ?? '' }}</p>
                @if($facility->tax_number ?? null)<p class="text-xs tone-muted">{{ __('الرقم الضريبي') }}: {{ $facility->tax_number }}</p>@endif
            </div>
            <div class="text-left">
                <p class="text-2xl font-black tone-text">{{ $isReceipt ? __('سند قبض') : __('سند صرف') }}</p>
                <p class="font-mono font-bold" dir="ltr">{{ $voucher->number }}</p>
                <p class="text-xs tone-muted">{{ $voucher->voucher_date->format('Y-m-d') }}</p>
            </div>
        </div>

        <div class="rounded-xl tone-soft px-5 py-4 mb-6 flex items-center justify-between flex-wrap gap-3">
            <span class="text-sm">{{ __('المبلغ') }}</span>
            <span class="text-3xl font-black">{{ number_format((float) $voucher->amount, 2) }} <span class="text-base font-semibold">{{ __('ر.س') }}</span></span>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-4 text-sm mb-10">
            <div><dt class="tone-muted text-xs">{{ $isReceipt ? __('استلمنا من') : __('صرفنا إلى') }}</dt><dd class="font-semibold text-base">{{ $voucher->tr('party_name') }}</dd></div>
            <div><dt class="tone-muted text-xs">{{ __('طريقة الدفع') }}</dt><dd class="font-semibold">{{ $methods[$voucher->method] ?? $voucher->method }}@if($voucher->reference) — <span dir="ltr">{{ $voucher->reference }}</span>@endif</dd></div>
            <div class="sm:col-span-2"><dt class="tone-muted text-xs">{{ __('وذلك عن') }}</dt><dd class="font-semibold">{{ $voucher->tr('description') ?: '—' }}</dd></div>
            @if($voucher->invoice)<div><dt class="tone-muted text-xs">{{ __('الفاتورة') }}</dt><dd><a href="{{ route('facility.invoices.show', $voucher->invoice) }}" class="tone-text">{{ $voucher->invoice->invoice_number }}</a></dd></div>@endif
            @if($projectTitle)<div><dt class="tone-muted text-xs">{{ __('المشروع') }}</dt><dd>{{ $projectTitle }}</dd></div>@endif
            <div><dt class="tone-muted text-xs">{{ __('الصندوق / البنك') }}</dt><dd>{{ $voucher->cashAccount?->account_code }} — {{ $voucher->cashAccount?->account_name }}</dd></div>
            @if($voucher->counterAccount)<div><dt class="tone-muted text-xs">{{ __('الحساب المقابل') }}</dt><dd>{{ $voucher->counterAccount->account_code }} — {{ $voucher->counterAccount->account_name }}</dd></div>@endif
        </dl>

        <div class="grid grid-cols-3 gap-6 text-center text-xs tone-muted pt-10">
            <div><div class="border-t pt-2" style="border-color:var(--brand-border)">{{ __('المحاسب') }}<br><span class="tone-fg">{{ $voucher->creator?->name }}</span></div></div>
            <div><div class="border-t pt-2" style="border-color:var(--brand-border)">{{ __('المدير المالي') }}</div></div>
            <div><div class="border-t pt-2" style="border-color:var(--brand-border)">{{ $isReceipt ? __('المسلِّم') : __('المستلِم') }}</div></div>
        </div>
    </div>
</div>
@endsection

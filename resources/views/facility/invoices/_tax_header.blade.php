{{-- ترويسة الفاتورة الضريبية: العنوان وبيانات البائع والمشتري كما تتطلبها زاتكا --}}
@php($seller = $invoice->facility)
<div class="mb-8 border border-gray-200 rounded-lg p-4">
    <div class="flex justify-between items-center mb-4">
        <h4 class="text-2xl font-bold text-gray-900">{{ $invoice->taxInvoiceTitle() }}</h4>
        <button type="button" onclick="window.print()" class="border border-gray-300 text-gray-700 px-3 py-1 rounded-lg text-sm"><i class="fas fa-print ml-1"></i>{{ __('طباعة') }}</button>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-sm">
        <div class="space-y-1">
            <p class="font-semibold text-gray-700">{{ __('البائع') }}</p>
            <p>{{ $seller->name ?? '' }}</p>
            <p>{{ __('الرقم الضريبي:') }} <span dir="ltr">{{ $seller->tax_number ?? '—' }}</span></p>
            @if(!empty($seller->commercial_register_number))
                <p>{{ __('السجل التجاري:') }} <span dir="ltr">{{ $seller->commercial_register_number }}</span></p>
            @endif
            @if(!empty($seller->address))<p>{{ $seller->address }}</p>@endif
        </div>
        <div class="space-y-1">
            <p class="font-semibold text-gray-700">{{ __('المشتري') }}</p>
            <p>{{ $invoice->buyerDisplayName() ?? '—' }}</p>
            @if($invoice->isStandardTaxInvoice())
                <p>{{ __('الرقم الضريبي:') }} <span dir="ltr">{{ $invoice->buyer_vat_number ?: '—' }}</span></p>
                @if($invoice->buyer_cr_number)
                    <p>{{ __('السجل التجاري:') }} <span dir="ltr">{{ $invoice->buyer_cr_number }}</span></p>
                @endif
                @if($invoice->buyer_address)<p>{{ $invoice->buyer_address }}</p>@endif
            @endif
        </div>
    </div>
    <p class="text-xs text-gray-500 mt-3">{{ __('تاريخ الإصدار:') }} {{ optional($invoice->created_at)->format('Y-m-d H:i') }}</p>
</div>

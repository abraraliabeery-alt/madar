@extends('facility.layouts.app')

@section('title', __('تفاصيل الدفعة'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('facility.payments.index') }}">{{ __('المدفوعات') }}</a></li>
    <li class="breadcrumb-item active">{{ __('تفاصيل الدفعة') }}</li>
@endsection

@php
    $statusLabels = [
        'pending' => [__('معلق'), 'bg-yellow-100 text-yellow-800'],
        'confirmed' => [__('مؤكد'), 'bg-green-100 text-green-800'],
        'failed' => [__('فشل'), 'bg-red-100 text-red-800'],
        'refunded' => [__('مسترد'), 'bg-gray-100 text-gray-800'],
    ];
    [$statusLabel, $statusClass] = $statusLabels[$payment->status] ?? [$payment->status ?? '-', 'bg-gray-100 text-gray-800'];
    $product = $payment->contract?->product;
    $total = (float) $payment->amount + (float) $payment->processing_fee + (float) $payment->late_fee_paid - (float) $payment->discount_applied;
@endphp

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="w-full max-w-5xl mx-auto space-y-6">
        <div class="bg-white rounded-lg shadow-lg">
            <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 rounded-t-lg flex flex-wrap justify-between items-center gap-3">
                <div>
                    <h4 class="text-lg font-semibold text-gray-800 mb-1">
                        {{ __('تفاصيل الدفعة') }} {{ $payment->reference_number ?: '#' . $payment->id }}
                    </h4>
                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $statusClass }}">{{ $statusLabel }}</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('facility.payments.edit', $payment) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                        <i class="fas fa-edit"></i><span>{{ __('تعديل') }}</span>
                    </a>
                    @if($payment->status == 'pending')
                        <form method="POST" action="{{ route('facility.payments.confirm', $payment) }}">
                            @csrf
                            <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                                <i class="fas fa-check"></i><span>{{ __('تأكيد الدفعة') }}</span>
                            </button>
                        </form>
                        <form method="POST" action="{{ route('facility.payments.fail', $payment) }}">
                            @csrf
                            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                                <i class="fas fa-times"></i><span>{{ __('إلغاء الدفعة') }}</span>
                            </button>
                        </form>
                    @endif
                    @if($payment->status == 'confirmed' && optional($payment->invoice)->invoice_type !== 'purchase')
                        <form method="POST" action="{{ route('facility.payments.fail', $payment) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تسجيل الدفعة كمرتجعة (مثل شيك مرتجع)؟ سيعكس قيدها ويعود المبلغ مستحقا على الفاتورة.')) }})">
                            @csrf
                            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                                <i class="fas fa-rotate-left"></i><span>{{ $payment->payment_method === 'check' ? __('شيك مرتجع') : __('دفعة مرتجعة') }}</span>
                            </button>
                        </form>
                    @endif                    @if($payment->status == 'confirmed')
                        <form method="POST" action="{{ route('facility.payments.refund', $payment) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد من استرداد هذه الدفعة؟')) }})">
                            @csrf
                            <button type="submit" class="bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                                <i class="fas fa-undo"></i><span>{{ __('استرداد') }}</span>
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('facility.payments.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg flex items-center gap-2 transition-colors">
                        <i class="fas fa-arrow-right"></i><span>{{ __('رجوع') }}</span>
                    </a>
                </div>
            </div>

            <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
                <div>
                    <h5 class="text-base font-semibold text-gray-800 mb-4">{{ __('المعلومات الأساسية') }}</h5>
                    <dl class="divide-y divide-gray-100 text-sm">
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('رقم المرجع') }}</dt><dd class="text-gray-900">{{ $payment->reference_number ?: '-' }}</dd></div>
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('طريقة الدفع') }}</dt><dd class="text-gray-900">{{ $payment->getPaymentMethodDisplayName() }}</dd></div>
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('تاريخ الدفع') }}</dt><dd class="text-gray-900">{{ $payment->payment_date?->format('Y-m-d') ?? '-' }}</dd></div>
                        @if($payment->bank_name)
                            <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('اسم البنك') }}</dt><dd class="text-gray-900">{{ $payment->bank_name }}</dd></div>
                        @endif
                        @if($payment->check_number)
                            <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('رقم الشيك') }}</dt><dd class="text-gray-900">{{ $payment->check_number }}</dd></div>
                        @endif
                        @if($payment->installment_number)
                            <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('رقم القسط') }}</dt><dd class="text-gray-900">{{ $payment->installment_number }}</dd></div>
                        @endif
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('تاريخ الإنشاء') }}</dt><dd class="text-gray-900">{{ $payment->created_at?->format('Y-m-d H:i') }}</dd></div>
                    </dl>
                </div>

                <div>
                    <h5 class="text-base font-semibold text-gray-800 mb-4">{{ __('الارتباطات') }}</h5>
                    <dl class="divide-y divide-gray-100 text-sm">
                        <div class="py-2 flex justify-between">
                            <dt class="text-gray-500">{{ __('الفاتورة') }}</dt>
                            <dd>
                                @if($payment->invoice)
                                    <a href="{{ route('facility.invoices.show', $payment->invoice) }}" class="text-blue-600 hover:text-blue-900">
                                        {{ $payment->invoice->invoice_number ?: 'INV-' . $payment->invoice->id }}
                                    </a>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div class="py-2 flex justify-between">
                            <dt class="text-gray-500">{{ __('العقد') }}</dt>
                            <dd>
                                @if($payment->contract)
                                    <a href="{{ route('facility.contracts.show', $payment->contract) }}" class="text-blue-600 hover:text-blue-900">
                                        {{ $payment->contract->contract_number ?: 'CON-' . $payment->contract->id }}
                                    </a>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('العقار / المنتج') }}</dt><dd class="text-gray-900">{{ $product?->getTranslatedTitle() ?? '-' }}</dd></div>
                        <div class="py-2 flex justify-between"><dt class="text-gray-500">{{ __('العميل') }}</dt><dd class="text-gray-900">{{ $payment->contract?->user?->name ?? '-' }}</dd></div>
                    </dl>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg p-6">
            <h5 class="text-base font-semibold text-gray-800 mb-4">{{ __('ملخص المبالغ (SAR)') }}</h5>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 text-center">
                <div><div class="text-sm text-gray-500">{{ __('المبلغ') }}</div><div class="text-xl font-bold text-primary-600">{{ number_format((float) $payment->amount, 2) }}</div></div>
                <div><div class="text-sm text-gray-500">{{ __('رسوم المعالجة') }}</div><div class="text-xl font-bold text-yellow-600">{{ number_format((float) $payment->processing_fee, 2) }}</div></div>
                <div><div class="text-sm text-gray-500">{{ __('رسوم التأخير') }}</div><div class="text-xl font-bold text-orange-600">{{ number_format((float) $payment->late_fee_paid, 2) }}</div></div>
                <div><div class="text-sm text-gray-500">{{ __('الخصم') }}</div><div class="text-xl font-bold text-green-600">{{ number_format((float) $payment->discount_applied, 2) }}</div></div>
                <div><div class="text-sm text-gray-500">{{ __('الإجمالي') }}</div><div class="text-xl font-bold text-gray-900">{{ number_format($total, 2) }}</div></div>
            </div>
            @if($payment->notes)
                <div class="mt-6 border-t border-gray-100 pt-4">
                    <div class="text-sm text-gray-500 mb-1">{{ __('ملاحظات') }}</div>
                    <p class="text-gray-800 whitespace-pre-line">{{ $payment->notes }}</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

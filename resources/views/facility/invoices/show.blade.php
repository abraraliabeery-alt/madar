@extends('facility.layouts.app')

@section('title', __('تفاصيل الفاتورة'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('facility.invoices.index') }}">{{ __('الفواتير') }}</a></li>
    <li class="breadcrumb-item active">{{ __('تفاصيل الفاتورة') }}</li>
@endsection

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gradient-to-r from-primary-500 to-primary-600 text-white px-6 py-4 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-semibold">{{ __('تفاصيل الفاتورة -') }} {{ $invoice->invoice_number ?: 'INV-' . $invoice->id }} <x-audit-link :model="$invoice" class="text-xs font-normal text-white ms-2" /></h3>
                <div class="flex flex-wrap gap-2">
                    @if($invoice->status === 'draft')
                        <form method="POST" action="{{ route('facility.invoices.issue', $invoice) }}">
                            @csrf
                            <button class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg transition-colors"><i class="fas fa-paper-plane ml-1"></i>{{ __('إصدار') }}</button>
                        </form>
                    @elseif(in_array($invoice->status, ['sent', 'overdue'], true) && $invoice->remaining_amount > 0)
                        <a href="{{ route('facility.payments.create', ['invoice_id' => $invoice->id]) }}" class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg transition-colors"><i class="fas fa-hand-holding-dollar ml-1"></i>{{ __('تسجيل دفعة') }}</a>
                    @endif
                    @if(!in_array($invoice->status, ['cancelled', 'paid'], true) && (float) $invoice->paid_amount <= 0)
                        <form method="POST" action="{{ route('facility.invoices.cancel', $invoice) }}" onsubmit="return confirm('{{ $invoice->status === 'draft' ? __('إلغاء المسودة؟') : __('سيصدر إشعار دائن يعكس قيد الفاتورة بتاريخ اليوم. متابعة؟') }}')">
                            @csrf
                            <button class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg transition-colors"><i class="fas fa-ban ml-1"></i>{{ __('إلغاء الفاتورة') }}</button>
                        </form>
                    @endif
                    @if($invoice->isInClosedPeriod())
                        <span class="bg-white bg-opacity-20 text-white px-4 py-2 rounded-lg" title="{{ __('هذا المستند داخل فترة محاسبية مغلقة') }}"><i class="fas fa-lock ml-1"></i>{{ __('فترة مغلقة') }}</span>
                    @else
                    <a href="{{ route('facility.invoices.edit', $invoice) }}"
                       class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg transition-colors">
                        <i class="fas fa-edit mr-2"></i>
                        {{ __('تعديل') }}
                    </a>
                    @endif
                    <a href="{{ route('facility.invoices.index') }}" 
                       class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg transition-colors">
                        <i class="fas fa-arrow-left mr-2"></i>
                        {{ __('العودة') }}
                    </a>
                </div>
            </div>
        </div>

        <div class="p-6">
            <x-custom-fields-view :model="$invoice" />
            @include('facility.invoices._tax_header')

            <!-- معلومات الفاتورة -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <div>
                    <h5 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-file-invoice text-primary-600 mr-2"></i>
                        {{ __('معلومات الفاتورة') }}
                    </h5>
                    
                    <div class="space-y-4">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('رقم الفاتورة:') }}</span>
                            <span class="font-semibold">{{ $invoice->invoice_number ?: 'INV-' . $invoice->id }}</span>
                        </div>
                        
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('نوع الفاتورة:') }}</span>
                            <span class="font-semibold">
                                {{ $invoice->type_label }}
                            </span>
                        </div>
                        
                        {{-- before tax, the tax, and the total the client pays, so "paid" is read against the total --}}
                        @php
                            $hasExtras = (float) $invoice->tax_amount != 0 || (float) $invoice->late_fee_amount != 0 || (float) $invoice->discount_amount != 0;
                            $invRate = (float) $invoice->tax_rate * ((float) $invoice->tax_rate <= 1 ? 100 : 1);
                        @endphp
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ $hasExtras ? __('المبلغ قبل الضريبة:') : __('المبلغ:') }}</span>
                            <span class="font-semibold">{{ number_format($invoice->amount, 2) }} {{ __('ر.س') }}</span>
                        </div>
                        @if($hasExtras)
                            @if((float) $invoice->discount_amount != 0)
                                <div class="flex justify-between">
                                    <span class="text-gray-600">{{ __('الخصم:') }}</span>
                                    <span class="font-semibold">−{{ number_format($invoice->discount_amount, 2) }} {{ __('ر.س') }}</span>
                                </div>
                            @endif
                            @if((float) $invoice->late_fee_amount != 0)
                                <div class="flex justify-between">
                                    <span class="text-gray-600">{{ __('رسوم التأخير:') }}</span>
                                    <span class="font-semibold">{{ number_format($invoice->late_fee_amount, 2) }} {{ __('ر.س') }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('ضريبة القيمة المضافة') }}@if($invRate) ({{ rtrim(rtrim(number_format($invRate, 2), '0'), '.') }}%)@endif:</span>
                                <span class="font-semibold">{{ number_format($invoice->tax_amount, 2) }} {{ __('ر.س') }}</span>
                            </div>
                            <div class="flex justify-between pt-2 border-t">
                                <span class="text-gray-800 font-semibold">{{ __('الإجمالي شامل الضريبة:') }}</span>
                                <span class="font-bold text-lg">{{ number_format($invoice->getPayableTotal(), 2) }} {{ __('ر.س') }}</span>
                            </div>
                        @endif
                        
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('المبلغ المدفوع:') }}</span>
                            <span class="font-semibold text-green-600">{{ number_format($invoice->paid_amount, 2) }} {{ __('ر.س') }}</span>
                        </div>
                        
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('المبلغ المتبقي:') }}</span>
                            <span class="font-semibold text-red-600">{{ number_format($invoice->remaining_amount, 2) }} {{ __('ر.س') }}</span>
                        </div>
                        
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ الاستحقاق:') }}</span>
                            <span class="font-semibold">{{ $invoice->due_date ? $invoice->due_date->format('Y-m-d') : __('غير محدد') }}</span>
                        </div>
                        
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('الحالة:') }}</span>
                            <span class="px-3 py-1 rounded-full text-sm font-semibold
                                @if($invoice->status == 'paid') bg-green-100 text-green-800
                                @elseif($invoice->status == 'overdue') bg-red-100 text-red-800
                                @elseif($invoice->status == 'sent') bg-yellow-100 text-yellow-800
                                @else bg-gray-100 text-gray-800
                                @endif">
                                @switch($invoice->status)
                                    @case('draft') {{ __('مسودة') }} @break
                                    @case('sent') {{ __('مرسلة') }} @break
                                    @case('paid') {{ __('مدفوعة') }} @break
                                    @case('overdue') {{ __('متأخرة') }} @break
                                    @default {{ $invoice->status }}
                                @endswitch
                            </span>
                        </div>

                        @if($invoice->zatca_qr)
                            <div class="pt-4 mt-2 border-t border-gray-100 text-center">
                                <style>.zatca-qr svg{width:100%;height:auto;display:block}</style>
                                <div class="zatca-qr inline-block bg-white p-2 border border-gray-200 rounded" style="width:140px">
                                    {!! \App\Services\ZatcaService::qrSvg($invoice->zatca_qr) !!}
                                </div>
                                <p class="text-xs text-gray-400 mt-2">{{ __('رمز الفوترة الإلكترونية — زاتكا') }}</p>
                            </div>
                        @endif
                    </div>
                </div>

                <div>
                    <h5 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-handshake text-primary-600 mr-2"></i>
                        {{ __('معلومات العقد') }}
                    </h5>
                    
                    @if($invoice->contract)
                        <div class="space-y-4">
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('رقم العقد:') }}</span>
                                <span class="font-semibold">{{ $invoice->contract->contract_number ?: 'CON-' . $invoice->contract->id }}</span>
                            </div>
                            
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ $invoice->contract->contract_type === 'execution' ? __('المشروع:') : __('العقار:') }}</span>
                                <span class="font-semibold">{{ $invoice->contract->product->getTranslatedTitle() }}</span>
                            </div>
                            
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('العميل:') }}</span>
                                <span class="font-semibold">{{ $invoice->contract->client_display_name }}</span>
                            </div>
                            
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('إجمالي العقد:') }}</span>
                                <span class="font-semibold">{{ number_format($invoice->contract->total_amount, 2) }} {{ __('ر.س') }}</span>
                            </div>
                            
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('المبلغ المدفوع:') }}</span>
                                <span class="font-semibold text-green-600">{{ number_format($invoice->contract->paid_amount, 2) }} {{ __('ر.س') }}</span>
                            </div>
                            
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('المبلغ المتبقي:') }}</span>
                                <span class="font-semibold text-red-600">{{ number_format($invoice->contract->remaining_amount, 2) }} {{ __('ر.س') }}</span>
                            </div>
                        </div>
                    @else
                        <p class="text-gray-500">{{ __('لا يوجد عقد مرتبط') }}</p>
                    @endif
                </div>
            </div>

            <!-- تفاصيل إضافية -->
            @if($invoice->installment_number || $invoice->late_fee_amount || $invoice->discount_amount || $invoice->tax_rate)
                <div class="mb-8">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-cog text-primary-600 mr-2"></i>
                        {{ __('التفاصيل الإضافية') }}
                    </h5>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        @if($invoice->installment_number)
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <div class="text-sm text-gray-600">{{ __('رقم القسط') }}</div>
                                <div class="font-semibold">{{ $invoice->installment_number }}</div>
                            </div>
                        @endif
                        
                        @if($invoice->late_fee_amount)
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <div class="text-sm text-gray-600">{{ __('رسوم التأخير') }}</div>
                                <div class="font-semibold text-red-600">{{ number_format($invoice->late_fee_amount, 2) }} {{ __('ر.س') }}</div>
                            </div>
                        @endif
                        
                        @if($invoice->discount_amount)
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <div class="text-sm text-gray-600">{{ __('الخصم') }}</div>
                                <div class="font-semibold text-green-600">{{ number_format($invoice->discount_amount, 2) }} {{ __('ر.س') }}</div>
                            </div>
                        @endif
                        
                        @if($invoice->tax_rate)
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <div class="text-sm text-gray-600">{{ __('معدل الضريبة') }}</div>
                                <div class="font-semibold">{{ rtrim(rtrim(number_format((float) $invoice->tax_rate * ((float) $invoice->tax_rate <= 1 ? 100 : 1), 2), '0'), '.') }}%</div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- المدفوعات -->
            @if($invoice->payments && $invoice->payments->count() > 0)
                <div class="mb-8">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-credit-card text-primary-600 mr-2"></i>
                        {{ __('المدفوعات (') }}{{ $invoice->payments->count() }})
                    </h5>
                    
                    <div class="overflow-x-auto">
                        <table class="min-w-full bg-white border border-gray-200 rounded-lg">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('رقم الدفعة') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المبلغ') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('طريقة الدفع') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('التاريخ') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach($invoice->payments as $payment)
                                    <tr>
                                        <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                            {{ $payment->reference_number ?: 'PAY-' . $payment->id }}
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-900">
                                            {{ number_format($payment->amount, 2) }} SAR
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-900">
                                            @switch($payment->payment_method)
                                                @case('cash') {{ __('نقدا') }} @break
                                                @case('bank_transfer') {{ __('تحويل بنكي') }} @break
                                                @case('credit_card') {{ __('بطاقة ائتمان') }} @break
                                                @case('check') {{ __('شيك') }} @break
                                                @case('online') {{ __('عبر الإنترنت') }} @break
                                                @default {{ $payment->payment_method }}
                                            @endswitch
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-900">
                                            {{ $payment->payment_date ? $payment->payment_date->format('Y-m-d') : __('غير محدد') }}
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            <span class="px-2 py-1 text-xs rounded-full
                                                @if($payment->status == 'confirmed') bg-green-100 text-green-800
                                                @elseif($payment->status == 'pending') bg-yellow-100 text-yellow-800
                                                @elseif($payment->status == 'failed') bg-red-100 text-red-800
                                                @else bg-gray-100 text-gray-800
                                                @endif">
                                                @switch($payment->status)
                                                    @case('pending') {{ __('معلق') }} @break
                                                    @case('confirmed') {{ __('مؤكد') }} @break
                                                    @case('failed') {{ __('فشل') }} @break
                                                    @case('refunded') {{ __('مسترد') }} @break
                                                    @default {{ $payment->status }}
                                                @endswitch
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <!-- ملاحظات -->
            @if($invoice->notes || $invoice->payment_terms)
                <div class="mb-8">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-sticky-note text-primary-600 mr-2"></i>
                        {{ __('ملاحظات وشروط') }}
                    </h5>
                    
                    <div class="space-y-4">
                        @if($invoice->payment_terms)
                            <div>
                                <h6 class="font-medium text-gray-700 mb-2">{{ __('شروط الدفع:') }}</h6>
                                <p class="text-gray-600 bg-gray-50 p-3 rounded-lg">{{ $invoice->payment_terms }}</p>
                            </div>
                        @endif
                        
                        @if($invoice->notes)
                            <div>
                                <h6 class="font-medium text-gray-700 mb-2">{{ __('ملاحظات:') }}</h6>
                                <p class="text-gray-600 bg-gray-50 p-3 rounded-lg">{{ $invoice->notes }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- أزرار التحكم -->
            <div class="flex justify-end space-x-4 space-x-reverse pt-6 border-t border-gray-200">
                <a href="{{ route('facility.invoices.index') }}" 
                   class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg transition-colors">
                    <i class="fas fa-arrow-left mr-2"></i>
                    {{ __('العودة للقائمة') }}
                </a>
                @unless($invoice->isInClosedPeriod())
                <a href="{{ route('facility.invoices.edit', $invoice) }}" 
                   class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-2 rounded-lg transition-colors">
                    <i class="fas fa-edit mr-2"></i>
                    {{ __('تعديل الفاتورة') }}
                </a>
                @endunless
            </div>
        </div>
    </div>
</div>
@endsection



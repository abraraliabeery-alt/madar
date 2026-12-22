@extends('facility.layouts.app')

@section('title', __('إضافة فاتورة جديدة'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('facility.invoices.index') }}">{{ __('الفواتير') }}</a></li>
    <li class="breadcrumb-item active">{{ __('إضافة فاتورة جديدة') }}</li>
@endsection

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gradient-to-r from-primary-500 to-primary-600 text-white px-6 py-4 rounded-t-lg">
            <h3 class="text-xl font-semibold">{{ __('إضافة فاتورة جديدة') }}</h3>
        </div>

        <form method="POST" action="{{ route('facility.invoices.store') }}" id="invoiceForm" class="p-6">
            @csrf
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- معلومات أساسية -->
                <div>
                    <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-info-circle text-primary-600 mr-2"></i>
                        {{ __('المعلومات الأساسية') }}
                    </h5>
                    
                    <!-- العقد -->
                    <div class="mb-6">
                        <label for="contract_id" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('العقد') }} <span class="text-red-500">*</span>
                        </label>
                        <select name="contract_id" id="contract_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('contract_id') border-red-500 @enderror" required>
                            <option value="">{{ __('اختر العقد') }}</option>
                            @foreach($contracts as $contract)
                                <option value="{{ $contract->id }}" 
                                        data-product="{{ $contract->product->getTranslatedTitle() }}"
                                        data-user="{{ $contract->client_display_name }}"
                                        data-total="{{ $contract->total_amount }}"
                                        data-remaining="{{ $contract->remaining_amount }}"
                                        {{ old('contract_id') == $contract->id ? 'selected' : '' }}>
                                    {{ $contract->contract_number ?: 'CON-' . $contract->id }} - 
                                    {{ $contract->product->getTranslatedTitle() }} - 
                                    {{ $contract->client_display_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('contract_id')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- نوع الفاتورة -->
                    <div class="mb-6">
                        <label for="invoice_type" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('نوع الفاتورة') }} <span class="text-red-500">*</span>
                        </label>
                        <select name="invoice_type" id="invoice_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('invoice_type') border-red-500 @enderror" required>
                            <option value="">{{ __('اختر نوع الفاتورة') }}</option>
                            @foreach($invoiceTypes as $value => $label)
                                <option value="{{ $value }}" {{ old('invoice_type') == $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('invoice_type')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- المبلغ -->
                    <div class="mb-6">
                        <label for="amount" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('المبلغ') }} <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="number" 
                                   name="amount" 
                                   id="amount" 
                                   step="0.01" 
                                   min="0" 
                                   value="{{ old('amount') }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-12 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('amount') border-red-500 @enderror" 
                                   required>
                            <span class="absolute left-3 top-2 text-gray-500 flex items-center" id="amount_currency">
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                SAR
                            </span>
                        </div>
                        @error('amount')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- تاريخ الاستحقاق -->
                    <div class="mb-6">
                        <label for="due_date" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('تاريخ الاستحقاق') }} <span class="text-red-500">*</span>
                        </label>
                        <input type="date" 
                               name="due_date" 
                               id="due_date" 
                               value="{{ old('due_date') }}"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('due_date') border-red-500 @enderror" 
                               required>
                        @error('due_date')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <!-- تفاصيل إضافية -->
                <div>
                    <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-cog text-primary-600 mr-2"></i>
                        {{ __('التفاصيل الإضافية') }}
                    </h5>

                    <!-- رقم القسط -->
                    <div class="mb-6">
                        <label for="installment_number" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('رقم القسط') }}
                        </label>
                        <input type="number" 
                               name="installment_number" 
                               id="installment_number" 
                               min="1" 
                               value="{{ old('installment_number') }}"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('installment_number') border-red-500 @enderror">
                        @error('installment_number')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- مبلغ القسط -->
                    <div class="mb-6">
                        <label for="installment_amount" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('مبلغ القسط') }}
                        </label>
                        <div class="relative">
                            <input type="number" 
                                   name="installment_amount" 
                                   id="installment_amount" 
                                   step="0.01" 
                                   min="0" 
                                   value="{{ old('installment_amount') }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-12 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('installment_amount') border-red-500 @enderror">
                            <span class="absolute left-3 top-2 text-gray-500 flex items-center" id="installment_currency">
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                SAR
                            </span>
                        </div>
                        @error('installment_amount')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- رسوم التأخير -->
                    <div class="mb-6">
                        <label for="late_fee_amount" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('رسوم التأخير') }}
                        </label>
                        <div class="relative">
                            <input type="number" 
                                   name="late_fee_amount" 
                                   id="late_fee_amount" 
                                   step="0.01" 
                                   min="0" 
                                   value="{{ old('late_fee_amount') }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-12 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('late_fee_amount') border-red-500 @enderror">
                            <span class="absolute left-3 top-2 text-gray-500 flex items-center" id="late_fee_currency">
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                SAR
                            </span>
                        </div>
                        @error('late_fee_amount')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- الخصم -->
                    <div class="mb-6">
                        <label for="discount_amount" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('الخصم') }}
                        </label>
                        <div class="relative">
                            <input type="number" 
                                   name="discount_amount" 
                                   id="discount_amount" 
                                   step="0.01" 
                                   min="0" 
                                   value="{{ old('discount_amount') }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-12 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('discount_amount') border-red-500 @enderror">
                            <span class="absolute left-3 top-2 text-gray-500 flex items-center" id="discount_currency">
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                SAR
                            </span>
                        </div>
                        @error('discount_amount')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- معدل الضريبة -->
                    <div class="mb-6">
                        <label for="tax_rate" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('معدل الضريبة (%)') }}
                        </label>
                        <input type="number" 
                               name="tax_rate" 
                               id="tax_rate" 
                               step="0.01" 
                               min="0" 
                               max="100" 
                               value="{{ old('tax_rate') }}"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('tax_rate') border-red-500 @enderror">
                        @error('tax_rate')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- تصنيف ضريبة القيمة المضافة -->
                    <div class="mb-6">
                        <label for="tax_category" class="block text-sm font-medium text-gray-700 mb-2">{{ __('تصنيف ضريبة القيمة المضافة') }}</label>
                        <select name="tax_category" id="tax_category" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            @foreach(\App\Services\TaxService::categoryLabels() as $k => $l)
                                <option value="{{ $k }}" @selected(old('tax_category', 'standard') === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 mt-1">{{ __('الإيجار السكني معفى، والتصدير خاضع بنسبة صفر. بيع العقار خارج ضريبة القيمة المضافة وتطبق عليه ضريبة التصرفات العقارية 5%.') }}</p>
                    </div>
                    @include('facility.invoices._buyer')


                    <!-- شروط الدفع -->
                    

                    <!-- ملاحظات -->
                    <div class="mb-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'payment_terms', 'label' => __('شروط الدفع'), 'type' => 'textarea', 'rows' => 3], ['key' => 'notes', 'label' => __('ملاحظات'), 'type' => 'textarea', 'rows' => 3]], 'items' => []])</div>
                </div>
            </div>

            <x-custom-fields entity="invoice" />

            <!-- أزرار التحكم -->
            <div class="flex justify-end space-x-4 space-x-reverse mt-8 pt-6 border-t border-gray-200">
                <a href="{{ route('facility.invoices.index') }}" 
                   class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg transition-colors">
                    {{ __('إلغاء') }}
                </a>
                <button type="submit" 
                        class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-2 rounded-lg transition-colors">
                    <i class="fas fa-save mr-2"></i>
                    {{ __('حفظ الفاتورة') }}
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-fill amount from contract
    const contractSelect = document.getElementById('contract_id');
    const amountInput = document.getElementById('amount');
    
    contractSelect.addEventListener('change', function() {
        const selectedOption = contractSelect.options[contractSelect.selectedIndex];
        if (selectedOption.value) {
            const remainingAmount = selectedOption.getAttribute('data-remaining');
            if (remainingAmount) {
                amountInput.value = remainingAmount;
            }
        }
    });
});
</script>
@endsection

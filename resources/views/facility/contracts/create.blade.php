@extends('facility.layouts.app')

@section('title', __('إضافة عقد جديد'))

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
            <h3 class="text-2xl font-bold text-gray-800">{{ __('إضافة عقد جديد') }}</h3>
            <a href="{{ route('facility.contracts.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                <i class="fas fa-arrow-left"></i>
                <span>{{ __('العودة للقائمة') }}</span>
            </a>
        </div>

        <form method="POST" action="{{ route('facility.contracts.store') }}">
            @csrf
            @if($lead)
                <input type="hidden" name="lead_id" value="{{ $lead->id }}">
            @endif
            <div class="p-6">
                @if($lead)
                    <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-3 mb-6 flex items-center gap-3">
                        <i class="fas fa-user-tag text-blue-500"></i>
                        <span class="text-blue-800">{{ __('عقد للعميل المحتمل:') }} <strong>{{ $lead->name }}</strong>{{ $lead->phone ? ' — ' . $lead->phone : '' }}</span>
                        <a href="{{ route('facility.leads.show', $lead) }}" class="ms-auto text-blue-600 text-sm">{{ __('ملف العميل') }}</a>
                    </div>
                @endif
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- معلومات أساسية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('المعلومات الأساسية') }}</h5>
                        
                        <div class="mb-4">
                            <label for="product_id" class="block text-sm font-medium text-gray-700 mb-2">{{ ($isContractor ?? false) ? __('المشروع') : __('العقار') }} <span class="text-red-500">*</span></label>
                            @include('components.select-filter', ['for' => 'product_id'])
                            <select name="product_id" id="product_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('product_id') border-red-500 @enderror" required>
                                <option value="">{{ ($isContractor ?? false) ? __('اختر المشروع') : __('اختر العقار') }}</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->id }}" {{ old('product_id', request('product_id', $lead->product_id ?? '')) == $product->id ? 'selected' : '' }}>
                                        {{ $product->getTranslatedTitle() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('product_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @unless(($isContractor ?? false))
                        <div class="mb-4">
                            <label for="offer_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('العرض') }}</label>
                            <select name="offer_id" id="offer_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('offer_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر العرض (اختياري)') }}</option>
                                @foreach($offers as $offer)
                                    <option value="{{ $offer->id }}" {{ old('offer_id') == $offer->id ? 'selected' : '' }}>
                                        {{ $offer->getTranslatedTitle() }} - {{ $offer->product->getTranslatedTitle() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('offer_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endunless

                        @if(($isContractor ?? false) && $acceptedBids->isNotEmpty())
                        <div class="mb-4">
                            <label for="accepted_bid_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('العرض المقبول (طلب تنفيذ)') }}</label>
                            <select id="accepted_bid_id" name="accepted_bid_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500">
                                <option value="">{{ __('اختر عرضا مقبولا لتعبئة القيمة') }}</option>
                                @foreach($acceptedBids as $bid)
                                    @php $reqTitle = ($bid->request->translations->firstWhere('locale', app()->getLocale()) ?? $bid->request->translations->first())?->title ?? __('طلب #').$bid->executionRequest->id; @endphp
                                    <option value="{{ $bid->id }}" data-amount="{{ $bid->price_total }}" data-product="{{ $bid->request->product_id }}">{{ $reqTitle }} — {{ number_format($bid->price_total) }} {{ __('ر.س') }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('اختيار عرض مقبول يعبئ المبلغ والمشروع تلقائيا') }}</p>
                        </div>
                        @endif

                        <div class="mb-4">
                            <label for="contract_type" class="block text-sm font-medium text-gray-700 mb-2">{{ __('نوع العقد') }} <span class="text-red-500">*</span></label>
                            <select name="contract_type" id="contract_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('contract_type') border-red-500 @enderror" required>
                                <option value="">{{ __('اختر نوع العقد') }}</option>
                                @foreach($contractTypes as $key => $value)
                                    <option value="{{ $key }}" {{ old('contract_type', request('contract_type')) == $key ? 'selected' : '' }}>
                                        {{ $value }}
                                    </option>
                                @endforeach
                            </select>
                            @error('contract_type')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @if($isContractor ?? false)
                        <div class="mb-4">
                            <label for="client_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل (المالك)') }} <span class="text-red-500">*</span></label>
                            <select name="client_id" id="client_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('client_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر العميل من السجل') }}</option>
                                @foreach($clients as $c)
                                    <option value="{{ $c->id }}" {{ old('client_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}{{ $c->phone ? ' — ' . $c->phone : '' }}</option>
                                @endforeach
                            </select>
                            @error('client_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-gray-400">{{ __('عميل جديد؟ سجله من') }} <a class="text-indigo-600 hover:underline" href="{{ route('facility.clients.create') }}">{{ __('سجل العملاء') }}</a></p>
                        </div>
                        <details class="mb-4">
                            <summary class="text-xs text-gray-500 cursor-pointer">{{ __('ربط العقد بحساب العميل في المنصة (اختياري)') }}</summary>
                            <div class="mt-2">
                        <div class="mb-4">
                            <label for="user_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل (حساب مستخدم)') }}</label>
                            <select name="user_id" id="user_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('user_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر العميل') }}</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>
                                        {{ $user->name }} - {{ $user->email }}
                                    </option>
                                @endforeach
                            </select>
                            @error('user_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                            </div>
                        </details>
                        @else
                        <div class="mb-4">
                            <label for="user_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل (حساب مستخدم)') }}</label>
                            <select name="user_id" id="user_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('user_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر العميل') }}</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>
                                        {{ $user->name }} - {{ $user->email }}
                                    </option>
                                @endforeach
                            </select>
                            @error('user_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endif

                        @if(!($isContractor ?? false))
                        <div class="mb-4">
                            <label for="tenant_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('المستأجر (بدون حساب)') }}</label>
                            <select name="tenant_id" id="tenant_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('tenant_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر المستأجر') }}</option>
                                @foreach($tenants as $tenant)
                                    <option value="{{ $tenant->id }}" {{ old('tenant_id') == $tenant->id ? 'selected' : '' }}>
                                        {{ $tenant->getTranslatedName() }}{{ $tenant->phone ? ' - ' . $tenant->phone : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('اختر عميل بلا حساب أو مستأجر مسجل — أحدهما مطلوب') }}</p>
                            @error('tenant_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endif

                        @unless(($isContractor ?? false))
                        <div class="mb-4">
                            <label for="owner_id" class="block text-sm font-medium text-gray-700 mb-2">{{ ($isContractor ?? false) ? __('المالك / العميل') : __('المالك (حساب مستخدم)') }}</label>
                            <select name="owner_id" id="owner_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('owner_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر المالك') }}</option>
                                @foreach($owners as $owner)
                                    <option value="{{ $owner->id }}" {{ old('owner_id') == $owner->id ? 'selected' : '' }}>
                                        {{ $owner->name }} - {{ $owner->email }}
                                    </option>
                                @endforeach
                            </select>
                            @error('owner_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endunless

                        @if(!($isContractor ?? false))
                        <div class="mb-4">
                            <label for="property_owner_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('المالك (بدون حساب)') }}</label>
                            <select name="property_owner_id" id="property_owner_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('property_owner_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر مالك بدون حساب') }}</option>
                                @foreach($propertyOwners as $pOwner)
                                    <option value="{{ $pOwner->id }}" {{ old('property_owner_id') == $pOwner->id ? 'selected' : '' }}>
                                        {{ $pOwner->name }}@if($pOwner->phone) - {{ $pOwner->phone }}@endif
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('اتركه فارغا إذا كانت الوحدة ملك الشركة') }}</p>
                            @error('property_owner_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endif
                    </div>

                    <!-- التفاصيل المالية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('التفاصيل المالية') }}</h5>
                        
                        <div class="mb-4">
                            <label for="total_amount" class="block text-sm font-medium text-gray-700 mb-2">{{ ($isContractor ?? false) ? __('قيمة العقد (قبل الضريبة)') : __('المبلغ الإجمالي') }} <span class="text-red-500">*</span></label>
                            <div class="flex">
                                <input type="number" name="total_amount" id="total_amount" 
                                       class="flex-1 border border-gray-300 rounded-l-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('total_amount') border-red-500 @enderror" 
                                       value="{{ old('total_amount') }}" step="0.01" min="0" required>
                                <span class="border border-gray-300 rounded-r-lg px-3 py-2 bg-gray-50 text-gray-700 flex items-center">
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                    {{ __('ريال سعودي') }}
                                </span>
                            </div>
                            @error('total_amount')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @if(!($isContractor ?? false))
                        <div class="mb-4">
                            <label for="deposit_amount" class="block text-sm font-medium text-gray-700 mb-2">{{ __('مبلغ العربون') }}</label>
                            <input type="number" name="deposit_amount" id="deposit_amount" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('deposit_amount') border-red-500 @enderror" 
                                   value="{{ old('deposit_amount') }}" step="0.01" min="0">
                            @error('deposit_amount')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="commission_rate" class="block text-sm font-medium text-gray-700 mb-2">{{ __('نسبة العمولة (%)') }}</label>
                            <input type="number" name="commission_rate" id="commission_rate" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('commission_rate') border-red-500 @enderror" 
                                   value="{{ old('commission_rate') }}" step="0.01" min="0" max="100">
                            @error('commission_rate')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @else
                            @include('facility.contracts._advance_terms', ['contract' => null])
                        @endif

                        @unless(($isContractor ?? false))
                        <div class="mb-4">
                            <label for="late_fee_rate" class="block text-sm font-medium text-gray-700 mb-2">{{ __('نسبة الرسوم المتأخرة (%)') }}</label>
                            <input type="number" name="late_fee_rate" id="late_fee_rate" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('late_fee_rate') border-red-500 @enderror" 
                                   value="{{ old('late_fee_rate') }}" step="0.01" min="0" max="100">
                            @error('late_fee_rate')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endunless

                        @unless(($isContractor ?? false))
                        <div class="mb-4">
                            <label for="early_payment_discount" class="block text-sm font-medium text-gray-700 mb-2">{{ __('خصم الدفع المبكر') }}</label>
                            <input type="number" name="early_payment_discount" id="early_payment_discount" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('early_payment_discount') border-red-500 @enderror" 
                                   value="{{ old('early_payment_discount') }}" step="0.01" min="0">
                            @error('early_payment_discount')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endunless
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
                    <!-- تواريخ العقد -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('تواريخ العقد') }}</h5>
                        
                        <div class="mb-4">
                            <label for="start_date" class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ البداية') }} <span class="text-red-500">*</span></label>
                            <input type="date" name="start_date" id="start_date" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('start_date') border-red-500 @enderror" 
                                   value="{{ old('start_date') }}" required>
                            @error('start_date')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="end_date" class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ النهاية') }}</label>
                            <input type="date" name="end_date" id="end_date" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('end_date') border-red-500 @enderror" 
                                   value="{{ old('end_date') }}">
                            @error('end_date')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="contract_duration_months" class="block text-sm font-medium text-gray-700 mb-2">{{ __('مدة العقد (بالشهور)') }}</label>
                            <input type="number" name="contract_duration_months" id="contract_duration_months" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('contract_duration_months') border-red-500 @enderror" 
                                   value="{{ old('contract_duration_months') }}" min="1">
                            @error('contract_duration_months')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- شروط الدفع -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('شروط الدفع') }}</h5>
                        
                        <div class="mb-4">
                            <label for="payment_frequency" class="block text-sm font-medium text-gray-700 mb-2">{{ ($isContractor ?? false) ? __('دفعات ثابتة (اختياري)') : __('تكرار الدفع') }}</label>
                            <select name="payment_frequency" id="payment_frequency" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('payment_frequency') border-red-500 @enderror">
                                <option value="">{{ __('اختر تكرار الدفع') }}</option>
                                <option value="monthly" {{ old('payment_frequency') == 'monthly' ? 'selected' : '' }}>{{ __('شهري') }}</option>
                                <option value="quarterly" {{ old('payment_frequency') == 'quarterly' ? 'selected' : '' }}>{{ __('ربعي') }}</option>
                                <option value="yearly" {{ old('payment_frequency') == 'yearly' ? 'selected' : '' }}>{{ __('سنوي') }}</option>
                                <option value="custom" {{ old('payment_frequency') == 'custom' ? 'selected' : '' }}>{{ __('مخصص') }}</option>
                            </select>
                            @if(($isContractor ?? false))<p class="mt-1 text-xs text-gray-500">{{ __('اتركه فاضي إذا الفوترة بالمستخلصات حسب الإنجاز — وهذا الأغلب في المقاولات.') }}</p>@endif
                            @error('payment_frequency')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="total_installments" class="block text-sm font-medium text-gray-700 mb-2">{{ __('إجمالي الأقساط') }}</label>
                            <input type="number" name="total_installments" id="total_installments" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('total_installments') border-red-500 @enderror" 
                                   value="{{ old('total_installments') }}" min="1">
                            @error('total_installments')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <!-- الشروط والأحكام -->
                <div class="mt-8">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('الشروط والأحكام') }}</h5>
                    
                    <div class="mb-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'content', 'label' => __('الشروط والأحكام'), 'type' => 'textarea', 'rows' => 4, 'requiredFirst' => false]], 'items' => []])</div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        @unless(($isContractor ?? false))
                        <div class="mb-4">
                            <label for="renewal_terms" class="block text-sm font-medium text-gray-700 mb-2">{{ __('شروط التجديد') }}</label>
                            <textarea name="renewal_terms" id="renewal_terms" rows="3" 
                                      class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('renewal_terms') border-red-500 @enderror">{{ old('renewal_terms') }}</textarea>
                            @error('renewal_terms')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @endunless

                        <div class="mb-4">
                            <label for="termination_terms" class="block text-sm font-medium text-gray-700 mb-2">{{ __('شروط الإنهاء') }}</label>
                            <textarea name="termination_terms" id="termination_terms" rows="3" 
                                      class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('termination_terms') border-red-500 @enderror">{{ old('termination_terms') }}</textarea>
                            @error('termination_terms')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6"><x-custom-fields entity="contract" /></div>

            <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex justify-between">
                <a href="{{ route('facility.contracts.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-times"></i>
                    <span>{{ __('إلغاء') }}</span>
                </a>
                <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-save"></i>
                    <span>{{ __('حفظ العقد') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Auto-calculate end date based on duration
    document.getElementById('contract_duration_months').addEventListener('input', function() {
        const startDate = document.getElementById('start_date').value;
        const duration = parseInt(this.value);
        
        if (startDate && duration) {
            const start = new Date(startDate);
            const end = new Date(start);
            end.setMonth(end.getMonth() + duration);
            
            document.getElementById('end_date').value = end.toISOString().split('T')[0];
        }
    });

    // Auto-calculate installments based on payment frequency
    document.getElementById('payment_frequency').addEventListener('change', function() {
        const duration = parseInt(document.getElementById('contract_duration_months').value);
        const frequency = this.value;
        
        if (duration && frequency) {
            let installments = 0;
            switch(frequency) {
                case 'monthly':
                    installments = duration;
                    break;
                case 'quarterly':
                    installments = Math.ceil(duration / 3);
                    break;
                case 'yearly':
                    installments = Math.ceil(duration / 12);
                    break;
            }
            
            if (installments > 0) {
                document.getElementById('total_installments').value = installments;
            }
        }
    });

    // Auto-calculate commission amount
    const commEl = document.getElementById('commission_rate');
    if (commEl) commEl.addEventListener('input', function() {
        const totalAmount = parseFloat(document.getElementById('total_amount').value);
        const rate = parseFloat(this.value);
        if (totalAmount && rate) {
            const commission = (totalAmount * rate) / 100;
            console.log('Commission amount:', commission);
        }
    });

    // Accepted execution bid → autofill amount + project
    const bidEl = document.getElementById('accepted_bid_id');
    if (bidEl) bidEl.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        if (opt.dataset.amount) document.getElementById('total_amount').value = opt.dataset.amount;
        if (opt.dataset.product) document.getElementById('product_id').value = opt.dataset.product;
    });
</script>
@endpush
@extends('facility.layouts.app')

@section('title', __('عرض تفاصيل العرض'))

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
            <h3 class="text-2xl font-bold text-gray-800">{{ __('تفاصيل العرض') }}</h3>
            <div class="flex space-x-3 space-x-reverse">
                <a href="{{ route('facility.offers.edit', $offer) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-edit"></i>
                    <span>{{ __('تعديل') }}</span>
                </a>
                <a href="{{ route('facility.offers.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-arrow-right"></i>
                    <span>{{ __('العودة للقائمة') }}</span>
                </a>
            </div>
        </div>

        <div class="p-6">
            <!-- معلومات أساسية -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('المعلومات الأساسية') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('العنوان:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $offer->offer_title ?: __('عرض ') . $offer->offer_type }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('نوع العرض:') }}</span>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                @switch($offer->offer_type)
                                    @case('sale') {{ __('بيع') }} @break
                                    @case('rent_monthly') {{ __('إيجار شهري') }} @break
                                    @case('rent_yearly') {{ __('إيجار سنوي') }} @break
                                    @case('rent_daily') {{ __('إيجار يومي') }} @break
                                @endswitch
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('العقار:') }}</span>
                            <a href="{{ route('facility.products.show', $offer->product) }}" class="text-blue-600 hover:text-blue-800 font-medium">
                                {{ $offer->product->getTranslatedTitle() }}
                            </a>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('الأولوية:') }}</span>
                            <div class="flex items-center">
                                <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                                    <div class="bg-primary-600 h-2 rounded-full" style="width: {{ $offer->priority * 10 }}%"></div>
                                </div>
                                <span class="text-sm text-gray-600">{{ $offer->priority }}</span>
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('الحالة:') }}</span>
                            @if($offer->isActive())
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('نشط') }}</span>
                            @elseif($offer->isExpired())
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('منتهي') }}</span>
                            @else
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">{{ __('غير نشط') }}</span>
                            @endif
                        </div>
                        @if($offer->is_featured)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('مميز:') }}</span>
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">{{ __('نعم') }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('التفاصيل المالية') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('السعر:') }}</span>
                            <span class="font-bold text-lg text-gray-800 flex items-center">
                                {{ number_format($offer->price, 2) }}
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="20" height="20" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                            </span>
                        </div>
                        @if($offer->deposit_amount)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('العربون:') }}</span>
                                <span class="font-semibold text-gray-800 flex items-center">
                                    {{ number_format($offer->deposit_amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </span>
                            </div>
                        @endif
                        @if($offer->commission_rate)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('نسبة العمولة:') }}</span>
                                <span class="font-semibold text-gray-800">{{ number_format($offer->commission_rate * 100, 2) }}%</span>
                            </div>
                        @endif
                        @if($offer->commission_amount)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('مبلغ العمولة:') }}</span>
                                <span class="font-semibold text-gray-800 flex items-center">
                                    {{ number_format($offer->commission_amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- تواريخ العقد -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('تواريخ العقد') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ البداية:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $offer->valid_from ? \Carbon\Carbon::parse($offer->valid_from)->format('Y-m-d') : __('غير محدد') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ النهاية:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $offer->valid_to ? \Carbon\Carbon::parse($offer->valid_to)->format('Y-m-d') : __('غير محدد') }}</span>
                        </div>
                        @if($offer->min_contract_duration)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('مدة العقد الأدنى:') }}</span>
                                <span class="font-semibold text-gray-800">{{ $offer->min_contract_duration }} {{ __('شهر') }}</span>
                            </div>
                        @endif
                        @if($offer->max_contract_duration)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('مدة العقد القصوى:') }}</span>
                                <span class="font-semibold text-gray-800">{{ $offer->max_contract_duration }} {{ __('شهر') }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('إعدادات إضافية') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تجديد تلقائي:') }}</span>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $offer->auto_renew ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                {{ $offer->auto_renew ? __('نعم') : __('لا') }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ الإنشاء:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $offer->created_at->format('Y-m-d H:i') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('آخر تحديث:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $offer->updated_at->format('Y-m-d H:i') }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- الوصف والشروط -->
            @if($offer->offer_description || $offer->terms_conditions || $offer->special_conditions || $offer->marketing_notes)
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('الوصف والشروط') }}</h5>
                    <div class="space-y-4">
                        @if($offer->offer_description)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('وصف العرض:') }}</h6>
                                <p class="text-gray-600">{{ $offer->offer_description }}</p>
                            </div>
                        @endif
                        @if($offer->terms_conditions)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('الشروط والأحكام:') }}</h6>
                                <p class="text-gray-600">{{ $offer->terms_conditions }}</p>
                            </div>
                        @endif
                        @if($offer->special_conditions)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('شروط خاصة:') }}</h6>
                                <p class="text-gray-600">{{ $offer->special_conditions }}</p>
                            </div>
                        @endif
                        @if($offer->marketing_notes)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('ملاحظات تسويقية:') }}</h6>
                                <p class="text-gray-600">{{ $offer->marketing_notes }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection


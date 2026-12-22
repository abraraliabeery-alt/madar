@extends('facility.layouts.app')

@section('title', __('عرض تفاصيل العقد'))

@section('content')
@php $isContractor = (bool) auth()->user()?->facilities()->first()?->isContractor(); @endphp
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap justify-between items-center gap-3">
            <h3 class="text-2xl font-bold text-gray-800">{{ __('تفاصيل العقد') }} <x-audit-link :model="$contract" class="text-xs font-normal tone-muted ms-2" /></h3>
            <div class="flex flex-wrap gap-2">
                @if($contract->status === 'draft')
                    <form method="POST" action="{{ route('facility.contracts.update-status', $contract) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('اعتماد العقد كموقع؟ بعدها يدخل في ربحية المشروع والتقارير.')) }})">
                        @csrf
                        <input type="hidden" name="status" value="active">
                        <button class="btn btn-primary"><i class="fas fa-file-signature me-1"></i>{{ __('اعتماد العقد (تم التوقيع)') }}</button>
                    </form>
                @endif
                @if($contract->status === 'active')
                    <form method="POST" action="{{ route('facility.contracts.renew', $contract) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إنشاء عقد تجديد بنفس البيانات؟')) }})">
                        @csrf
                        <button class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                            <i class="fas fa-rotate"></i>
                            <span>{{ __('تجديد') }}</span>
                        </button>
                    </form>
                @endif
                @if(in_array($contract->status, ['draft', 'active'], true))
                    <form method="POST" action="{{ route('facility.contracts.cancel', $contract) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إلغاء العقد؟ تلغى فواتيره غير المدفوعة، وتبقى الفواتير التي عليها دفعات.')) }})">
                        @csrf
                        <button class="btn btn-outline-secondary"><i class="fas fa-ban me-1"></i>{{ __('إلغاء العقد') }}</button>
                    </form>
                @endif
                @if($contract->contract_type === 'rent')
                <button type="button" onclick="navigator.clipboard.writeText(@js(URL::signedRoute('tenant-portal.contract', ['contract' => $contract->id]))).then(() => this.innerHTML = '<i class=\'fas fa-check\'></i> <span>{{ __('تم النسخ!') }}</span>')"
                        class="bg-sky-600 hover:bg-sky-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-link"></i>
                    <span>{{ __('رابط المستأجر') }}</span>
                </button>
                @php
                    $portalLink = URL::signedRoute('tenant-portal.contract', ['contract' => $contract->id]);
                    $waText = __('مرحبا، هذا رابط متابعة عقدك رقم ') . ($contract->contract_number ?? $contract->id) . __(' — تقدر منه تشوف الفواتير وترفع طلبات الصيانة:
') . $portalLink;
                    $tenantPhone = preg_replace('/\D/', '', (string) ($contract->tenant->phone ?? ''));
                    $waUrl = 'https://wa.me/' . ($tenantPhone !== '' ? $tenantPhone . '?' : '?') . 'text=' . urlencode($waText);
                @endphp
                <a href="{{ $waUrl }}" target="_blank" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors" title="{{ __('إرسال الرابط للمستأجر عبر واتساب') }}">
                    <i class="fab fa-whatsapp"></i>
                    <span>{{ __('واتساب') }}</span>
                </a>
                @endif
                <a href="{{ route('facility.contracts.edit', $contract) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                    <i class="fas fa-edit"></i>
                    <span>{{ __('تعديل') }}</span>
                </a>
                <a href="{{ route('facility.contracts.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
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
                            <span class="text-gray-600">{{ __('رقم العقد:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $contract->contract_number ?? 'N/A' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('نوع العقد:') }}</span>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                {{ __('enums.contract_type.' . $contract->contract_type) !== 'enums.contract_type.' . $contract->contract_type ? __('enums.contract_type.' . $contract->contract_type) : $contract->contract_type }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ $isContractor ? __('المشروع:') : __('العقار:') }}</span>
                            <a href="{{ $isContractor ? route('facility.projects.show', $contract->product) : route('facility.products.show', $contract->product) }}" class="text-blue-600 hover:text-blue-800 font-medium">
                                {{ $contract->product->getTranslatedTitle() }}
                            </a>
                        </div>
                        @if($contract->offer)
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('العرض:') }}</span>
                            <a href="{{ route('facility.offers.show', $contract->offer) }}" class="text-blue-600 hover:text-blue-800 font-medium">
                                {{ $contract->offer->getTranslatedTitle() }}
                            </a>
                        </div>
                        @endif
                        @if($contract->executionBid)
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('طلب التنفيذ:') }}</span>
                            <a href="{{ route('facility.execution-requests.show', $contract->executionBid->request) }}" class="text-blue-600 hover:text-blue-800 font-medium">
                                {{ ($contract->executionBid->request->translations->firstWhere('locale', app()->getLocale()) ?? $contract->executionBid->request->translations->first())?->title ?? __('طلب #').$contract->executionBid->request->id }}
                            </a>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('المنفذ:') }}</span>
                            <span class="font-medium text-gray-800">{{ $contract->executionBid->executorFacility?->name ?? '—' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('قيمة العرض المقبول:') }}</span>
                            <span class="font-medium text-gray-800">{{ number_format($contract->executionBid->price_total, 2) }}</span>
                        </div>
                        @endif
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('الحالة:') }}</span>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                @switch($contract->status)
                                    @case('active') bg-green-100 text-green-800 @break
                                    @case('expired') bg-red-100 text-red-800 @break
                                    @case('cancelled') bg-gray-100 text-gray-800 @break
                                    @default bg-yellow-100 text-yellow-800
                                @endswitch">
                                {{ __('enums.contract_status.' . $contract->status) !== 'enums.contract_status.' . $contract->status ? __('enums.contract_status.' . $contract->status) : $contract->status }}
                            </span>
                        </div>
                        @if($contract->contract_type === 'rent')
                        <div class="pt-2 border-t border-gray-200">
                            <span class="text-gray-600 text-sm block mb-1">{{ __('توثيق إيجار:') }}</span>
                            @if($contract->ejar_contract_number)
                                <div class="flex items-center justify-between">
                                    <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-800">
                                        <i class="fas fa-shield-halved ml-1"></i> {{ __('موثق:') }} {{ $contract->ejar_contract_number }}
                                    </span>
                                    <form action="{{ route('facility.contracts.ejar', $contract) }}" method="POST" class="flex gap-1">
                                        @csrf
                                        <input type="text" name="ejar_contract_number" value="" placeholder="{{ __('تحديث الرقم') }}" class="text-xs border border-gray-300 rounded px-2 py-1 w-28">
                                        <button class="text-xs text-blue-600 hover:underline">{{ __('حفظ') }}</button>
                                    </form>
                                </div>
                            @else
                                <form action="{{ route('facility.contracts.ejar', $contract) }}" method="POST" class="flex gap-2">
                                    @csrf
                                    <input type="text" name="ejar_contract_number" placeholder="{{ __('رقم عقد إيجار') }}" class="flex-1 text-sm border border-gray-300 rounded px-2 py-1">
                                    <button class="bg-emerald-600 text-white text-xs px-3 py-1 rounded">{{ __('تسجيل') }}</button>
                                </form>
                                <a href="{{ route('facility.contracts.ejar-data', $contract) }}" class="text-xs text-blue-600 hover:underline mt-1 inline-block">
                                    <i class="fas fa-copy ml-1"></i>{{ __('عرض بيانات التوثيق') }}
                                </a>
                            @endif
                        </div>
                        @endif
                    </div>
                </div>

                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('أطراف العقد') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('العميل:') }}</span>
                            <div class="text-right">
                                <div class="font-semibold text-gray-800">{{ $contract->client_name ?: ($contract->facilityClient?->name ?? $contract->tenant?->getTranslatedName() ?? $contract->user?->name ?? '—') }}</div>
                                <div class="text-sm text-gray-600" dir="ltr">{{ $contract->client_phone ?: ($contract->facilityClient?->phone ?? $contract->tenant?->phone ?? $contract->user?->email) }}</div>
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ $contract->contract_type === 'execution' ? __('المقاول:') : __('المالك:') }}</span>
                            <div class="text-right">
                                @if($contract->contract_type === 'execution')
                                    <div class="font-semibold text-gray-800">{{ $contract->facility?->name }}</div>
                                @else
                                <div class="font-semibold text-gray-800">{{ $contract->propertyOwner->name ?? $contract->owner?->name ?? '—' }}</div>
                                <div class="text-sm text-gray-600">{{ $contract->propertyOwner->phone ?? $contract->owner?->email }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="md:col-span-2"><x-custom-fields-view :model="$contract" /></div>

                @unless($isContractor)
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('مسار الوساطة والعمولات') }}</h5>
                    @php
                        $commissionParties = $contract->commissions;
                        $hasCommissions = $commissionParties && $commissionParties->count() > 0;
                    @endphp
                    {{-- نموذج إضافة وسيط جديد بسيط --}}
                    <form method="POST" action="{{ route('facility.contracts.commissions.store', $contract) }}" class="mb-4 space-y-2">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 text-xs">
                            <div>
                                <label class="block text-gray-600 mb-1">{{ __('اسم الوسيط') }}</label>
                                <input type="text" name="name" class="w-full px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="{{ __('مثال: صديق محيل') }}">
                            </div>
                            <div>
                                <label class="block text-gray-600 mb-1">{{ __('الدور') }}</label>
                                <input type="text" name="role" class="w-full px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="{{ __('مثال: مسوق أو وسيط أو وكيل') }}">
                            </div>
                            <div>
                                <label class="block text-gray-600 mb-1">{{ __('نوع العمولة') }}</label>
                                <select name="commission_type" class="w-full px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    <option value="percentage">{{ __('نسبة % من قيمة العقد') }}</option>
                                    <option value="fixed">{{ __('مبلغ ثابت') }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-gray-600 mb-1">{{ __('القيمة') }}</label>
                                <input type="number" step="0.01" name="commission_value" class="w-full px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="{{ __('مثال: 1 أو 5000') }}">
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="inline-flex items-center px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white text-xs font-medium rounded-md shadow-sm">
                                <i class="fas fa-plus ml-1 text-[10px]"></i>
                                {{ __('إضافة وسيط') }}
                            </button>
                        </div>
                    </form>
                    @if($hasCommissions)
                        <div class="space-y-3 text-sm">
                            <div>
                                <span class="text-gray-600 block mb-1">{{ __('مسار الوساطة (من المصدر حتى المشتري):') }}</span>
                                <div class="flex flex-wrap items-center gap-1">
                                    @foreach($commissionParties as $index => $party)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-xs font-medium">
                                            {{ $party->name ?? optional($party->user)->name ?? __('وسيط') }}
                                            @if($party->role)
                                                <span class="mx-1 text-[10px] text-purple-500">({{ $party->role }})</span>
                                            @endif
                                        </span>
                                        @if(!$loop->last)
                                            <span class="text-gray-400 text-xs mx-1">→</span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>

                            <div class="flex justify-between items-center mt-3">
                                <span class="text-gray-600">{{ __('إجمالي عمولات الوسطاء:') }}</span>
                                <span class="font-bold text-gray-900 flex items-center">
                                    {{ number_format($contract->total_commissions_amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </span>
                            </div>

                            <details class="mt-3">
                                <summary class="text-xs text-blue-600 cursor-pointer hover:underline">{{ __('عرض تفاصيل العمولات') }}</summary>
                                <div class="mt-2 border-t border-gray-200 pt-2 space-y-1 text-xs text-gray-700">
                                    @foreach($commissionParties as $party)
                                        <div class="flex justify-between">
                                            <span>
                                                {{ $party->name ?? optional($party->user)->name ?? __('وسيط') }}
                                                @if($party->role)
                                                    <span class="text-gray-400">({{ $party->role }})</span>
                                                @endif
                                            </span>
                                            <span>
                                                {{ number_format($party->calculated_amount, 2) }} {{ __('ر.س') }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        </div>
                    @else
                        <p class="text-sm text-gray-500">{{ __('لا توجد بيانات وساطة مسجلة لهذا العقد حتى الآن.') }}</p>
                    @endif
                </div>
                @endunless
            </div>

            @include('facility.contracts._claims_summary')

            <!-- التفاصيل المالية ومسار الوساطة -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('التفاصيل المالية') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('المبلغ الإجمالي:') }}</span>
                            <span class="font-bold text-lg text-gray-800 flex items-center">
                                {{ number_format($contract->total_amount, 2) }}
                                <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="20" height="20" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                            </span>
                        </div>
                        @if($contract->deposit_amount)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('العربون:') }}</span>
                                <span class="font-semibold text-gray-800 flex items-center">
                                    {{ number_format($contract->deposit_amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </span>
                            </div>
                        @endif
                        @if((float) $contract->commission_rate > 0)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('نسبة العمولة:') }}</span>
                                <span class="font-semibold text-gray-800">{{ number_format($contract->commission_rate, 2) }}%</span>
                            </div>
                        @endif
                        @if((float) $contract->late_fee_rate > 0)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('نسبة الرسوم المتأخرة:') }}</span>
                                <span class="font-semibold text-gray-800">{{ number_format($contract->late_fee_rate, 2) }}%</span>
                            </div>
                        @endif
                        @if((float) $contract->early_payment_discount > 0)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('خصم الدفع المبكر:') }}</span>
                                <span class="font-semibold text-gray-800 flex items-center">
                                    {{ number_format($contract->early_payment_discount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('تواريخ العقد') }}</h5>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ البداية:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $contract->start_date ? $contract->start_date->format('Y-m-d') : __('غير محدد') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ النهاية:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $contract->end_date ? $contract->end_date->format('Y-m-d') : __('غير محدد') }}</span>
                        </div>
                        @if($contract->contract_duration_months)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('مدة العقد:') }}</span>
                                <span class="font-semibold text-gray-800">{{ $contract->contract_duration_months }} {{ __('شهر') }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between">
                            <span class="text-gray-600">{{ __('تاريخ الإنشاء:') }}</span>
                            <span class="font-semibold text-gray-800">{{ $contract->created_at->format('Y-m-d H:i') }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- شروط الدفع -->
            @if($contract->payment_frequency || $contract->total_installments)
                <div class="bg-gray-50 rounded-lg p-6 mb-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('شروط الدفع') }}</h5>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        @if($contract->payment_frequency)
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('تكرار الدفع:') }}</span>
                                <span class="font-semibold text-gray-800">
                                    @switch($contract->payment_frequency)
                                        @case('monthly') {{ __('شهري') }} @break
                                        @case('quarterly') {{ __('ربعي') }} @break
                                        @case('yearly') {{ __('سنوي') }} @break
                                        @case('custom') {{ __('مخصص') }} @break
                                        @default {{ $contract->payment_frequency }}
                                    @endswitch
                                </span>
                            </div>
                        @endif
                        @if($contract->total_installments && ($contract->contract_type !== 'execution' || $contract->payment_frequency))
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('إجمالي الأقساط:') }}</span>
                                @php $installments = $contract->contract_type === 'rent' ? ($contract->invoices()->where('invoice_type', 'rent')->where('status', '!=', 'cancelled')->count() ?: $contract->total_installments) : $contract->total_installments; @endphp<span class="font-semibold text-gray-800">{{ $installments }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- الشروط والأحكام -->
            @if($contract->terms_conditions || $contract->terms_conditions_ar || $contract->renewal_terms || $contract->termination_terms)
                <div class="bg-gray-50 rounded-lg p-6">
                    <h5 class="text-lg font-semibold text-gray-800 mb-4">{{ __('الشروط والأحكام') }}</h5>
                    <div class="space-y-4">
                        @php($termsRow = $contract->translations->filter(fn ($t) => filled($t->content))->sortByDesc(fn ($t) => [$t->locale === app()->getLocale(), $t->locale === config('app.fallback_locale')])->first())
                        @if($termsRow?->content || $contract->terms_conditions)
                            <div>
                                <p class="text-gray-600 whitespace-pre-line">{{ $termsRow?->content ?? $contract->terms_conditions }}</p>
                            </div>
                        @endif
                        @if($contract->renewal_terms)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('شروط التجديد:') }}</h6>
                                <p class="text-gray-600">{{ $contract->renewal_terms }}</p>
                            </div>
                        @endif
                        @if($contract->termination_terms)
                            <div>
                                <h6 class="font-semibold text-gray-700 mb-2">{{ __('شروط الإنهاء:') }}</h6>
                                <p class="text-gray-600">{{ $contract->termination_terms }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection


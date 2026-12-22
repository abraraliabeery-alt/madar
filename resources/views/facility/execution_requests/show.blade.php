@extends('facility.layouts.app')

@section('title', __('facility.execution_requests.title'))
@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            @php
                $translation = $executionRequest->translations->firstWhere('locale', app()->getLocale()) ?? $executionRequest->translations->first()
                    ?? $executionRequest->translations->first();
            @endphp
            <h1 class="text-2xl font-semibold text-gray-800 mb-1">
                {{ $translation->title ?? ('#'.$executionRequest->id) }}
            </h1>
            <p class="text-sm text-gray-500">{{ __('إدارة العروض المقدمة على هذا الطلب.') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('facility.execution-requests.index') }}" class="text-sm text-gray-500 hover:text-gray-700">{{ __('عودة لطلبات التنفيذ') }}</a>
            @if($executionRequest->status !== 'awarded' && $executionRequest->status !== 'cancelled')
                <a href="{{ route('facility.execution-requests.edit', $executionRequest) }}" class="text-sm text-indigo-600 hover:text-indigo-800">{{ __('تعديل') }}</a>
                <form method="POST" action="{{ route('facility.execution-requests.cancel', $executionRequest) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إلغاء الطلب؟ سيتم رفض العروض المعلقة.')) }})">
                    @csrf
                    <button type="submit" class="text-sm text-red-600 hover:text-red-800">{{ __('إلغاء الطلب') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-4">
            <div class="bg-white shadow-sm rounded-lg p-5">
                <h2 class="text-sm font-semibold text-gray-700 mb-3">{{ __('بيانات الطلب') }}</h2>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm mb-4">
                    <div>
                        <div class="text-xs text-gray-400">{{ __('الحالة') }}</div>
                        <div class="font-medium">{{ __('enums.execution_request_status.' . $executionRequest->status) !== 'enums.execution_request_status.' . $executionRequest->status ? __('enums.execution_request_status.' . $executionRequest->status) : $executionRequest->status }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400">{{ __('الأولوية') }}</div>
                        <div class="font-medium">{{ \App\Enums\ExecutionRequestPriority::normalize($executionRequest->priority)->label() }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400">{{ __('النوع') }}</div>
                        <div class="font-medium">{{ $executionRequest->type ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400">{{ __('الميزانية') }}</div>
                        <div class="font-medium">
                            @if($executionRequest->budget_min || $executionRequest->budget_max)
                                {{ $executionRequest->budget_min ? number_format($executionRequest->budget_min) : '—' }} – {{ $executionRequest->budget_max ? number_format($executionRequest->budget_max) : '—' }}
                            @else — @endif
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400">{{ __('التاريخ المستهدف') }}</div>
                        <div class="font-medium">{{ $executionRequest->due_date ?? '—' }}</div>
                    </div>
                </div>
                <div class="space-y-2 text-sm text-gray-700">
                    @if($translation && $translation->description)
                        <p class="whitespace-pre-line">{{ $translation->description }}</p>
                    @else
                        <p class="text-gray-400 text-xs">{{ __('لا يوجد وصف مفصل.') }}</p>
                    @endif
                </div>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-5">
                <h2 class="text-sm font-semibold text-gray-700 mb-4 flex items-center">
                    <i class="fas fa-gavel ml-2 text-indigo-600"></i>
                    {{ __('العروض المقدمة') }}
                </h2>

                <div class="space-y-3">
                    @forelse($executionRequest->bids as $bid)
                        <div class="border border-gray-100 rounded-lg p-4 flex flex-col md:flex-row md:items-center md:justify-between">
                            <div class="space-y-1 text-sm">
                                <div class="text-gray-800 font-medium">
                                    {{ optional($bid->executorUser)->name ?? __('منفذ مجهول') }}
                                </div>
                                <div class="text-xs text-gray-500">
                                    {{ __('المبلغ الكلي:') }} {{ $bid->price_total ? number_format($bid->price_total) . ' ' . ($bid->currency ?? 'SAR') : __('غير محدد') }}
                                </div>
                                <div class="text-xs text-gray-500">
                                    {{ __('المدة:') }} {{ $bid->duration_days ? $bid->duration_days . __(' يوم') : __('غير محددة') }}
                                    {{ __('• الضمان:') }} {{ $bid->warranty_months ? $bid->warranty_months . __(' شهر') : __('غير محدد') }}
                                </div>
                                @if(isset($bid->data['notes']) && $bid->data['notes'])
                                    <div class="text-xs text-gray-600 mt-1 whitespace-pre-line">{{ $bid->data['notes'] }}</div>
                                @endif
                            </div>
                            <div class="mt-3 md:mt-0 flex items-center gap-2">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium
                                    @if($bid->status === 'accepted') bg-emerald-100 text-emerald-700
                                    @elseif($bid->status === 'rejected') bg-red-100 text-red-700
                                    @else bg-gray-100 text-gray-600 @endif">
                                    {{ __('enums.execution_bid_status.' . $bid->status) }}
                                </span>
                                @if($bid->status === 'pending' && $executionRequest->status === 'open')
                                    <form method="POST" action="{{ route('facility.execution-requests.bids.accept', [$executionRequest, $bid]) }}"
                                          onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('ترسي هذا العرض؟ سيتم رفض بقية العروض وتوليد مشروع التنفيذ تلقائيا.')) }})">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-[11px] font-medium hover:bg-emerald-700">
                                            <i class="fas fa-gavel ml-1"></i>{{ __('ترسية') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400">{{ __('لا توجد عروض حتى الآن.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-white shadow-sm rounded-lg p-5">
                <h2 class="text-sm font-semibold text-gray-700 mb-3">{{ __('إضافة عرض منفذ (يدوي)') }}</h2>
                @if($executionRequest->status === 'open')
                <form method="POST" action="{{ route('facility.execution-requests.bids.store', $executionRequest) }}" class="space-y-3">
                    @csrf

                    <div>
                        <label for="executor_user_id" class="block text-xs font-medium text-gray-600 mb-1">{{ __('المنفذ') }} <span class="text-red-500">*</span></label>
                        <select id="executor_user_id" name="executor_user_id" required class="w-full border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                            <option value="">{{ __('اختر المنفذ...') }}</option>
                            @foreach($executors as $executor)
                                <option value="{{ $executor->id }}">{{ $executor->name ?? $executor->email }}</option>
                            @endforeach
                        </select>
                        @error('executor_user_id') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('المبلغ الكلي (اختياري)') }}</label>
                        <input type="number" step="0.01" name="price_total" class="w-full border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('المدة (أيام)') }}</label>
                            <input type="number" name="duration_days" class="w-full border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('الضمان (أشهر)') }}</label>
                            <input type="number" name="warranty_months" class="w-full border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('ملاحظات العرض (اختياري)') }}</label>
                        <textarea name="notes" rows="3" class="w-full border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500 text-sm" placeholder="{{ __('ملخص ما يشمله هذا العرض، شروط خاصة، مراحل التنفيذ...') }}"></textarea>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="inline-flex items-center px-4 py-2 rounded-lg bg-indigo-600 text-white text-xs font-medium hover:bg-indigo-700">
                            {{ __('حفظ العرض') }}
                        </button>
                    </div>
                </form>
                @else
                    <p class="text-xs text-gray-400">{{ __('الطلب ليس مفتوحا لاستقبال عروض.') }}</p>
                @endif
                @error('execution')
                    <p class="mt-3 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>
</div>
@endsection

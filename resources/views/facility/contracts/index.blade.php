@extends('facility.layouts.app')

@section('title', __('إدارة العقود'))

@section('content')
<div class="fl-page">
    <div class="fl-header">
        <h1>{{ __('إدارة العقود') }} <small>({{ number_format($contracts->total()) }})</small></h1>
        <div class="fl-actions">
            <a href="{{ route('facility.contracts.create') }}" class="btn tone-solid">
                <i class="fas fa-plus"></i>
                <span>{{ __('إضافة عقد جديد') }}</span>
            </a>
            <a href="{{ route('facility.contracts.statistics') }}" class="btn tone-outline">
                <i class="fas fa-chart-bar"></i>
                <span>{{ __('الإحصائيات') }}</span>
            </a>
        </div>
    </div>
    <form method="GET" class="fl-filter">
        <input type="search" name="search" aria-label="{{ __('بحث') }}" placeholder="{{ __('البحث في العقود...') }}" value="{{ request('search') }}">
        <select name="type" aria-label="{{ __('النوع') }}">
            <option value="">{{ __('جميع الأنواع') }}</option>
            <option value="sale" {{ request('type') == 'sale' ? 'selected' : '' }}>{{ __('بيع') }}</option>
            <option value="rent" {{ request('type') == 'rent' ? 'selected' : '' }}>{{ __('إيجار') }}</option>
            <option value="execution" {{ request('type') == 'execution' ? 'selected' : '' }}>{{ __('عقد تنفيذ / مقاولات') }}</option>
        </select>
        <select name="status" aria-label="{{ __('الحالة') }}">
            <option value="">{{ __('جميع الحالات') }}</option>
            <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>{{ __('مسودة') }}</option>
            <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>{{ __('نشط') }}</option>
            <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>{{ __('مكتمل') }}</option>
            <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>{{ __('ملغي') }}</option>
        </select>
        <x-custom-fields-filters :fields="$cfFields" />
        <div class="fl-actions">
            <button type="submit" class="btn tone-solid"><i class="fas fa-search"></i>{{ __('بحث') }}</button>
            <a class="btn tone-outline" href="{{ route('facility.contracts.index') }}">{{ __('تفريغ') }}</a>
        </div>
    </form>

    @if($contracts->count() > 0)
        <div class="fl-table">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('رقم العقد') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('العقار') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('العميل') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('النوع') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المبلغ الإجمالي') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المدة') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الأقساط المسددة') }}</th>
                        @foreach($cfColumns as $col)
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ $col->getTranslatedName() }}</th>
                        @endforeach
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @foreach($contracts as $contract)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <a class="fw-bold" href="{{ route('facility.contracts.show', $contract) }}"><bdi>{{ $contract->contract_number ?: 'CON-' . $contract->id }}</bdi></a>
                                @if($contract->is_verified)
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('موثق') }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($contract->product)
                                    <a href="{{ route('facility.products.show', $contract->product) }}" class="fl-name text-sm text-blue-600 hover:text-blue-900" title="{{ $contract->product->getTranslatedTitle() }}">
                                        {{ $contract->product->getTranslatedTitle() }}
                                    </a>
                                @else
                                    <span class="text-sm text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900">{{ $contract->client_name ?: ($contract->facilityClient?->name ?? $contract->tenant?->getTranslatedName() ?? $contract->user?->name ?? '—') }}</div>
                                <div class="text-sm text-gray-500">{{ $contract->client_phone ?: ($contract->facilityClient?->phone ?? $contract->tenant?->phone ?? $contract->user?->email) }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $contract->contract_type == 'sale' ? 'bg-green-100 text-green-800' : ($contract->contract_type == 'execution' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800') }}">
                                    {{ __('enums.contract_type.' . $contract->contract_type) !== 'enums.contract_type.' . $contract->contract_type ? __('enums.contract_type.' . $contract->contract_type) : $contract->contract_type }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900 flex items-center">
                                    {{ number_format($contract->total_amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </div>
                                @if($contract->deposit_amount)
                                    <div class="text-sm text-gray-500 flex items-center">
                                        {{ __('عربون:') }} {{ number_format($contract->deposit_amount, 2) }}
                                        <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="12" height="12" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                @if($contract->contract_duration_months)
                                    {{ $contract->contract_duration_months }} {{ __('شهر') }}
                                @elseif($contract->end_date && $contract->start_date)
                                    @php $termDays = (int) $contract->start_date->copy()->startOfDay()->diffInDays($contract->end_date->copy()->startOfDay()) + 1; $termMonths = (int) round($contract->start_date->floatDiffInMonths($contract->end_date->copy()->addDay())); @endphp
                                    @if($termMonths >= 1){{ $termMonths }} {{ __('شهر') }}@else{{ $termDays }} {{ __('يوم') }}@endif
                                @else
                                    {{ __('غير محدد') }}
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php
                                    // rent leases count paid rent invoices; other contracts keep their instalment counter
                                    $paidPct = $contract->contract_type === 'rent' && $contract->rent_invoices_count
                                        ? 100 * $contract->rent_paid_count / $contract->rent_invoices_count
                                        : $contract->getProgressPercentage();
                                @endphp
                                <div class="flex items-center">
                                    <div class="w-24 bg-gray-200 rounded-full h-2 mr-2">
                                        <div class="bg-blue-600 h-2 rounded-full" style="width: {{ $paidPct }}%"></div>
                                    </div>
                                    <span class="text-sm text-gray-600">{{ round($paidPct) }}%</span>
                                </div>
                                <div class="text-sm text-gray-500 mt-1">
                                    @if($contract->contract_type === 'rent' && $contract->rent_invoices_count)
                                        {{ $contract->rent_paid_count }}/{{ $contract->rent_invoices_count }} {{ __('قسط') }}
                                    @else
                                        {{ $contract->paid_installments }}/{{ $contract->total_installments }} {{ __('قسط') }}
                                    @endif
                                </div>
                            </td>
                            @foreach($cfColumns as $col)
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ ($cfValues->get($contract->id)?->get($col->id)?->display()) ?: '—' }}</td>
                            @endforeach
                            <td class="px-6 py-4 whitespace-nowrap">
                                @switch($contract->status)
                                    @case('draft')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">{{ __('مسودة') }}</span>
                                        @break
                                    @case('active')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('نشط') }}</span>
                                        @break
                                    @case('completed')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">{{ __('مكتمل') }}</span>
                                        @break
                                    @case('cancelled')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('ملغي') }}</span>
                                        @break
                                @endswitch
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2 rtl:space-x-reverse">
                                    <a href="{{ route('facility.contracts.show', $contract) }}" class="text-blue-600 hover:text-blue-900 p-1 rounded" title="{{ __('عرض التفاصيل') }}">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('facility.contracts.edit', $contract) }}" class="text-yellow-600 hover:text-yellow-900 p-1 rounded" title="{{ __('تعديل') }}">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    @if($contract->status == 'active' && $contract->canBeRenewed())
                                        <form method="POST" action="{{ route('facility.contracts.renew', $contract) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="text-green-600 hover:text-green-900 p-1 rounded" title="{{ __('تجديد العقد') }}">
                                                <i class="fas fa-redo"></i>
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('facility.contracts.destroy', $contract) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد من حذف هذا العقد؟')) }})">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-900 p-1 rounded" title="{{ __('حذف') }}">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="flex justify-center mt-6">
            {{ $contracts->appends(request()->query())->links() }}
        </div>
    @else
        <div class="text-center py-12">
            <i class="fas fa-file-contract text-6xl text-gray-400 mb-4"></i>
            <h5 class="text-lg font-medium text-gray-900 mb-2">{{ __('لا توجد عقود') }}</h5>
        </div>
    @endif
</div>
@endsection

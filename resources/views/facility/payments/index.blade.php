@extends('facility.layouts.app')

@section('title', __('إدارة المدفوعات'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="flex justify-center">
        <div class="w-full max-w-7xl">
            <div class="bg-white rounded-lg shadow-lg">
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 rounded-t-lg">
                    <div class="flex justify-between items-center">
                        <h4 class="text-lg font-semibold text-gray-800 mb-0">{{ __('إدارة المدفوعات') }}</h4>
                        <div class="flex space-x-2 rtl:space-x-reverse">
                            <a href="{{ route('facility.payments.create') }}" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                                <i class="fas fa-plus"></i>
                                <span>{{ __('إضافة دفعة جديدة') }}</span>
                            </a>
                            <a href="{{ route('facility.payments.statistics') }}" class="bg-cyan-600 hover:bg-cyan-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                                <i class="fas fa-chart-bar"></i>
                                <span>{{ __('الإحصائيات') }}</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- فلترة وبحث -->
                <div class="p-6">
                    <div class="flex flex-wrap gap-2 mb-4" data-no-unify>
                        @foreach(['' => __('الكل'), 'in' => __('تحصيل من العملاء'), 'out' => __('سداد للموردين')] as $d => $lb)
                            @php $on = (string) request('direction', '') === (string) $d; @endphp
                            <a href="{{ route('facility.payments.index', array_filter(array_merge(request()->except('page', 'direction'), ['direction' => $d]))) }}" class="px-3 py-1.5 rounded-full text-xs font-semibold {{ $on ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $on ? 'color:var(--brand-bg) !important' : '' }}">{{ $lb }}</a>
                        @endforeach
                    </div>
                    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                        <div>
                            <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">{{ __('جميع الطرق') }}</option>
                                <option value="cash" {{ request('method') == 'cash' ? 'selected' : '' }}>{{ __('نقدا') }}</option>
                                <option value="bank_transfer" {{ request('method') == 'bank_transfer' ? 'selected' : '' }}>{{ __('تحويل بنكي') }}</option>
                                <option value="credit_card" {{ request('method') == 'credit_card' ? 'selected' : '' }}>{{ __('بطاقة ائتمان') }}</option>
                                <option value="check" {{ request('method') == 'check' ? 'selected' : '' }}>{{ __('شيك') }}</option>
                                <option value="online" {{ request('method') == 'online' ? 'selected' : '' }}>{{ __('دفع إلكتروني') }}</option>
                            </select>
                        </div>
                        <div>
                            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">{{ __('جميع الحالات') }}</option>
                                <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>{{ __('معلق') }}</option>
                                <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }}>{{ __('مؤكد') }}</option>
                                <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>{{ __('فشل') }}</option>
                                <option value="refunded" {{ request('status') == 'refunded' ? 'selected' : '' }}>{{ __('مسترد') }}</option>
                            </select>
                        </div>
                        <div>
                            <input type="text" name="search" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="{{ __('البحث في المدفوعات...') }}" value="{{ request('search') }}">
                        </div>
                        <div>
                            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition-colors">{{ __('بحث') }}</button>
                        </div>
                    </form>

                    @if($payments->count() > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المرجع') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الفاتورة') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('العقد') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ $facility?->isContractor() ? __('المشروع') : __('العقار') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الطريقة') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المبلغ') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('التاريخ') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الإجراءات') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($payments as $payment)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @php $isOut = $payment->invoice?->invoice_type === \App\Services\FinancialStatsService::PURCHASE_TYPE; @endphp
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs mb-1 {{ $isOut ? 'tone-outline' : 'tone-soft' }}"><i class="fas {{ $isOut ? 'fa-arrow-up' : 'fa-arrow-down' }}"></i>{{ $isOut ? __('سداد مورد') : __('تحصيل') }}</span>
                                                <div class="text-sm font-medium text-gray-900">
                                                    {{ $payment->reference_number ?: 'PAY-' . $payment->id }}
                                                </div>
                                                @if($payment->payment_reference)
                                                    <div class="text-sm text-gray-500">{{ $payment->payment_reference }}</div>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @if($payment->invoice)
                                                    <a href="{{ route('facility.invoices.show', $payment->invoice) }}" class="text-sm text-blue-600 hover:text-blue-900">
                                                        {{ $payment->invoice->invoice_number ?: 'INV-' . $payment->invoice->id }}
                                                    </a>
                                                @else
                                                    <span class="text-sm text-gray-500">-</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @if($payment->contract)
                                                    <a href="{{ route('facility.contracts.show', $payment->contract) }}" class="text-sm text-blue-600 hover:text-blue-900">
                                                        {{ $payment->contract->contract_number ?: 'CON-' . $payment->contract->id }}
                                                    </a>
                                                @else
                                                    <span class="text-sm text-gray-500">-</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @if($payment->contract && $payment->contract->product)
                                                    <a href="{{ route('facility.products.show', $payment->contract->product) }}" class="text-sm text-blue-600 hover:text-blue-900">
                                                        {{ $payment->contract->product->getTranslatedTitle() }}
                                                    </a>
                                                @else
                                                    <span class="text-sm text-gray-500">-</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                                    {{ $payment->getPaymentMethodDisplayName() }}
                                                </span>
                                                @if($payment->bank_name)
                                                    <div class="text-sm text-gray-500 mt-1">{{ $payment->bank_name }}</div>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-medium text-gray-900 flex items-center">
                                                    {{ number_format($payment->amount, 2) }}
                                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                                </div>
                                                @if($payment->processing_fee > 0)
                                                    <div class="text-sm text-gray-500">{{ __('رسوم:') }} {{ number_format($payment->processing_fee, 2) }}</div>
                                                @endif
                                                @if($payment->installment_number)
                                                    <div class="text-sm text-blue-600">{{ __('قسط رقم') }} {{ $payment->installment_number }}</div>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-900">{{ $payment->payment_date->format('Y-m-d') }}</div>
                                                <div class="text-sm text-gray-500">{{ $payment->created_at->format('H:i') }}</div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @switch($payment->status)
                                                    @case('pending')
                                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">{{ __('معلق') }}</span>
                                                        @break
                                                    @case('confirmed')
                                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('مؤكد') }}</span>
                                                        @break
                                                    @case('failed')
                                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('فشل') }}</span>
                                                        @break
                                                    @case('refunded')
                                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">{{ __('مسترد') }}</span>
                                                        @break
                                                @endswitch
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <div class="flex space-x-2 rtl:space-x-reverse">
                                                    <a href="{{ route('facility.payments.show', $payment) }}" class="text-blue-600 hover:text-blue-900 p-1 rounded">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="{{ route('facility.payments.edit', $payment) }}" class="text-yellow-600 hover:text-yellow-900 p-1 rounded">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    @if($payment->status == 'pending')
                                                        <form method="POST" action="{{ route('facility.payments.confirm', $payment) }}" class="inline">
                                                            @csrf
                                                            <button type="submit" class="text-green-600 hover:text-green-900 p-1 rounded" title="{{ __('تأكيد الدفعة') }}">
                                                                <i class="fas fa-check"></i>
                                                            </button>
                                                        </form>
                                                        <form method="POST" action="{{ route('facility.payments.fail', $payment) }}" class="inline">
                                                            @csrf
                                                            <button type="submit" class="text-red-600 hover:text-red-900 p-1 rounded" title="{{ __('إلغاء الدفعة') }}">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        </form>
                                                    @endif
                                                    @if($payment->status == 'confirmed' && optional($payment->invoice)->invoice_type !== 'purchase')
                                                        <form method="POST" action="{{ route('facility.payments.fail', $payment) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تسجيل الدفعة كمرتجعة (مثل شيك مرتجع)؟ سيعكس قيدها ويعود المبلغ مستحقا على الفاتورة.')) }})">
                                                            @csrf
                                                            <button type="submit" class="text-red-600 hover:text-red-900 p-1 rounded" title="{{ $payment->payment_method === 'check' ? __('شيك مرتجع') : __('دفعة مرتجعة') }}">
                                                                <i class="fas fa-rotate-left"></i>
                                                            </button>
                                                        </form>
                                                    @endif                                                    @if($payment->status == 'confirmed')
                                                        <a href="{{ route('facility.accounting.vouchers.payment', $payment) }}" class="p-1 rounded" title="{{ __('طباعة السند') }}"><i class="fas fa-receipt"></i></a>
                                                        <form method="POST" action="{{ route('facility.payments.refund', $payment) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد من استرداد هذه الدفعة؟')) }})">
                                                            @csrf
                                                            <button type="submit" class="text-orange-600 hover:text-orange-900 p-1 rounded" title="{{ __('استرداد الدفعة') }}">
                                                                <i class="fas fa-undo"></i>
                                                            </button>
                                                        </form>
                                                    @endif
                                                    <form method="POST" action="{{ route('facility.payments.destroy', $payment) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد من حذف هذه الدفعة؟')) }})">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-red-600 hover:text-red-900 p-1 rounded">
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
                            {{ $payments->appends(request()->query())->links() }}
                        </div>
                    @else
                        <div class="text-center py-12">
                            <i class="fas fa-credit-card text-6xl text-gray-400 mb-4"></i>
                            <h5 class="text-lg font-medium text-gray-900 mb-2">{{ __('لا توجد مدفوعات') }}</h5>
                            <p class="text-gray-500 mb-6">{{ __('ابدأ بإضافة دفعة جديدة') }}</p>
                            <a href="{{ route('facility.payments.create') }}" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-lg inline-flex items-center space-x-2 rtl:space-x-reverse transition-colors">
                                <i class="fas fa-plus"></i>
                                <span>{{ __('إضافة دفعة جديدة') }}</span>
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Auto-submit form on filter change
    document.querySelectorAll('select[name="method"], select[name="status"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
</script>
@endpush

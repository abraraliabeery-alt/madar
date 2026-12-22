@extends('facility.layouts.app')

@section('title', __('إدارة الفواتير'))

@section('content')
@php $facility = $facility ?? auth()->user()?->mainFacility(); @endphp
<div class="fl-page">
    <div class="fl-header">
        <h1>{{ __('إدارة الفواتير') }} <small>({{ number_format($invoices->total()) }})</small></h1>
        <div class="fl-actions">
            <a href="{{ route('facility.invoices.create') }}" class="btn tone-solid">
                <i class="fas fa-plus"></i>
                <span>{{ __('إضافة فاتورة جديدة') }}</span>
            </a>
            <form method="POST" action="{{ route('facility.invoices.generate') }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إنشاء فواتير تلقائية للعقود النشطة المستحقة؟')) }});">
                @csrf
                <button type="submit" class="btn tone-outline">
                    <i class="fas fa-magic"></i>
                    <span>{{ __('إنشاء فواتير تلقائية') }}</span>
                </button>
            </form>
            <a href="{{ route('facility.invoices.statistics') }}" class="btn tone-outline">
                <i class="fas fa-chart-bar"></i>
                <span>{{ __('الإحصائيات') }}</span>
            </a>
        </div>
    </div>
    <form method="GET" class="fl-filter">
        @if(request('due') === 'today')
            <input type="hidden" name="due" value="today">
            <span class="small">{{ __('فواتير مستحقة اليوم') }}</span>
        @endif
        <input type="search" name="search" aria-label="{{ __('بحث') }}" placeholder="{{ __('البحث في الفواتير...') }}" value="{{ request('search') }}">
        <select name="type" aria-label="{{ __('النوع') }}">
            <option value="">{{ __('جميع الأنواع') }}</option>
            @if($facility?->isContractor())
            <option value="progress_claim" {{ request('type') == 'progress_claim' ? 'selected' : '' }}>{{ __('مستخلص إنجاز') }}</option>
            <option value="down_payment" {{ request('type') == 'down_payment' ? 'selected' : '' }}>{{ __('دفعة مقدمة') }}</option>
            <option value="retention" {{ request('type') == 'retention' ? 'selected' : '' }}>{{ __('محتجزات') }}</option>
            <option value="variation" {{ request('type') == 'variation' ? 'selected' : '' }}>{{ __('أعمال إضافية') }}</option>
            <option value="purchase" {{ request('type') == 'purchase' ? 'selected' : '' }}>{{ __('فاتورة مورد') }}</option>
            <option value="sale" {{ request('type') == 'sale' ? 'selected' : '' }}>{{ __('بيع') }}</option>
            @else
            <option value="rent" {{ request('type') == 'rent' ? 'selected' : '' }}>{{ __('إيجار') }}</option>
            <option value="sale" {{ request('type') == 'sale' ? 'selected' : '' }}>{{ __('بيع') }}</option>
            <option value="deposit" {{ request('type') == 'deposit' ? 'selected' : '' }}>{{ __('عربون') }}</option>
            <option value="commission" {{ request('type') == 'commission' ? 'selected' : '' }}>{{ __('عمولة') }}</option>
            <option value="refund" {{ request('type') == 'refund' ? 'selected' : '' }}>{{ __('استرداد') }}</option>
            @endif
        </select>
        <select name="status" aria-label="{{ __('الحالة') }}">
            <option value="">{{ __('جميع الحالات') }}</option>
            <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>{{ __('مسودة') }}</option>
            <option value="sent" {{ request('status') == 'sent' ? 'selected' : '' }}>{{ __('مرسل') }}</option>
            <option value="paid" {{ request('status') == 'paid' ? 'selected' : '' }}>{{ __('مدفوع') }}</option>
            <option value="overdue" {{ request('status') == 'overdue' ? 'selected' : '' }}>{{ __('متأخر') }}</option>
            <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>{{ __('ملغي') }}</option>
        </select>
        <x-custom-fields-filters :fields="$cfFields" />
        <div class="fl-actions">
            <button type="submit" class="btn tone-solid"><i class="fas fa-search"></i>{{ __('بحث') }}</button>
            <a class="btn tone-outline" href="{{ route('facility.invoices.index') }}">{{ __('تفريغ') }}</a>
        </div>
    </form>

    @if($invoices->count() > 0)
        @php $draftsOnPage = $invoices->where('status', 'draft')->count(); @endphp
        @if($draftsOnPage)
            <form id="bulkIssueForm" method="POST" action="{{ route('facility.invoices.issue-bulk') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إصدار الفواتير المحددة؟ بتنتقل من مسودة إلى مرسلة.')) }})" class="flex flex-wrap items-center gap-3 mb-3 p-3 rounded-lg tone-soft text-sm">
                @csrf
                <span class="tone-text"><i class="fas fa-file-circle-exclamation ml-1"></i>{{ $draftsOnPage }} {{ __('فاتورة مسودة في هذه الصفحة — ما تنحسب في المستحقات حتى تصدرها.') }}</span>
                <label class="inline-flex items-center gap-1 text-gray-700"><input type="checkbox" id="selectAllDrafts"> {{ __('تحديد كل المسودات') }}</label>
                <button type="submit" class="inline-flex items-center gap-1 tone-solid px-3 py-1.5 rounded-md"><i class="fas fa-paper-plane"></i>{{ __('إصدار المحدد') }}</button>
            </form>
        @endif
        <div class="fl-table">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        @if($draftsOnPage)<th class="px-3 py-3"></th>@endif
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('رقم الفاتورة') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('العقد') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ ($facility?->isContractor()) ? __('المشروع') : __('العقار') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('النوع') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المبلغ') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المدفوع') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المتبقي') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('تاريخ الاستحقاق') }}</th>
                        @foreach($cfColumns as $col)
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ $col->getTranslatedName() }}</th>
                        @endforeach
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @foreach($invoices as $invoice)
                        <tr class="{{ $invoice->isOverdue() ? 'bg-red-50' : 'hover:bg-gray-50' }}">
                            @if($draftsOnPage)<td class="px-3 py-4">@if($invoice->status === 'draft')<input type="checkbox" name="invoice_ids[]" value="{{ $invoice->id }}" form="bulkIssueForm" class="draft-check" aria-label="{{ __('رقم الفاتورة') }} {{ $invoice->invoice_number ?: $invoice->id }}">@endif</td>@endif
                            <td class="px-6 py-4 whitespace-nowrap">
                                <a class="fw-bold" href="{{ route('facility.invoices.show', $invoice) }}"><bdi>{{ $invoice->invoice_number ?: 'INV-' . $invoice->id }}</bdi></a>
                                @if($invoice->installment_number)
                                    <div class="text-sm text-gray-500">{{ __('قسط رقم') }} {{ $invoice->installment_number }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($invoice->contract)
                                    <a href="{{ route('facility.contracts.show', $invoice->contract) }}" class="text-sm text-blue-600 hover:text-blue-900">
                                        {{ $invoice->contract->contract_number ?: 'CON-' . $invoice->contract->id }}
                                    </a>
                                @else
                                    <span class="text-sm text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($invoice->contract?->product)
                                    <a href="{{ ($facility?->isContractor() && \Illuminate\Support\Facades\Route::has('facility.projects.show')) ? route('facility.projects.show', $invoice->contract->product) : route('facility.products.show', $invoice->contract->product) }}" class="text-sm text-blue-600 hover:text-blue-900">
                                        {{ $invoice->contract->product->getTranslatedTitle() }}
                                    </a>
                                @else
                                    <span class="text-sm text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                    {{ $invoice->invoice_type == 'sale' ? 'bg-green-100 text-green-800' : 
                                       ($invoice->invoice_type == 'rent' ? 'bg-blue-100 text-blue-800' : 'bg-yellow-100 text-yellow-800') }}">
                                    @switch($invoice->invoice_type)
                                        @case('rent') {{ __('إيجار') }} @break
                                        @case('sale') {{ __('بيع') }} @break
                                        @case('deposit') {{ __('عربون') }} @break
                                        @case('commission') {{ __('عمولة') }} @break
                                        @case('refund') {{ __('استرداد') }} @break
                                        @case('purchase') {{ __('فاتورة مورد') }} @break
                                        @case('progress_claim') {{ __('مستخلص إنجاز') }} @break
                                        @case('down_payment') {{ __('دفعة مقدمة') }} @break
                                        @case('retention') {{ __('محتجزات') }} @break
                                        @case('variation') {{ __('أعمال إضافية') }} @break
                                    @endswitch
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900 flex items-center">
                                    {{ number_format($invoice->amount, 2) }}
                                    <img src="{{ asset('Saudi_Riyal_Symbol.svg') }}" alt="SAR" width="16" height="16" style="display:inline-block;vertical-align:middle;margin-inline-end:.25rem">
                                </div>
                                @if($invoice->tax_amount > 0)
                                    <div class="text-sm text-gray-500">{{ __('ضريبة:') }} {{ number_format($invoice->tax_amount, 2) }}</div>
                                @endif
                                @if($invoice->late_fee_amount > 0)
                                    <div class="text-sm text-red-600">{{ __('رسوم تأخير:') }} {{ number_format($invoice->late_fee_amount, 2) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600">
                                {{ number_format($invoice->paid_amount, 2) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm {{ $invoice->remaining_amount > 0 ? 'text-red-600' : 'text-green-600' }}">
                                {{ number_format($invoice->remaining_amount, 2) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm {{ $invoice->isOverdue() ? 'text-red-600' : 'text-gray-900' }}">
                                    {{ $invoice->due_date->format('Y-m-d') }}
                                </div>
                                @if($invoice->isOverdue())
                                    <div class="text-sm text-red-600">{{ $invoice->getDaysUntilDue() }} {{ __('يوم متأخر') }}</div>
                                @endif
                            </td>
                            @foreach($cfColumns as $col)
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ ($cfValues->get($invoice->id)?->get($col->id)?->display()) ?: '—' }}</td>
                            @endforeach
                            <td class="px-6 py-4 whitespace-nowrap">
                                @switch($invoice->status)
                                    @case('draft')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">{{ __('مسودة') }}</span>
                                        @break
                                    @case('sent')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">{{ __('مرسل') }}</span>
                                        @break
                                    @case('paid')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('مدفوع') }}</span>
                                        @break
                                    @case('overdue')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('متأخر') }}</span>
                                        @break
                                    @case('cancelled')
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">{{ __('ملغي') }}</span>
                                        @break
                                @endswitch
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2 rtl:space-x-reverse">
                                    <a href="{{ route('facility.invoices.show', $invoice) }}" class="text-blue-600 hover:text-blue-900 p-1 rounded" title="{{ __('عرض التفاصيل') }}">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('facility.invoices.edit', $invoice) }}" class="text-yellow-600 hover:text-yellow-900 p-1 rounded" title="{{ __('تعديل') }}">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    @if($invoice->status === 'draft')
                                        <form method="POST" action="{{ route('facility.invoices.issue', $invoice) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="tone-text p-1 rounded" title="{{ __('إصدار الفاتورة') }}"><i class="fas fa-paper-plane"></i></button>
                                        </form>
                                    @endif
                                    @if(in_array($invoice->status, ['sent', 'overdue'], true) && $invoice->remaining_amount > 0)
                                        <a href="{{ route('facility.payments.create', ['invoice_id' => $invoice->id]) }}" class="tone-text p-1 rounded" title="{{ __('تسجيل دفعة') }}"><i class="fas fa-hand-holding-dollar"></i></a>
                                    @endif
                                    @if($invoice->needsReminder())
                                        <form method="POST" action="{{ route('facility.invoices.reminder', $invoice) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="text-orange-600 hover:text-orange-900 p-1 rounded" title="{{ __('إرسال تذكير') }}">
                                                <i class="fas fa-bell"></i>
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('facility.invoices.destroy', $invoice) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد من حذف هذه الفاتورة؟')) }})">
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
            {{ $invoices->appends(request()->query())->links() }}
        </div>
    @else
        <div class="text-center py-12">
            <i class="fas fa-file-invoice text-6xl text-gray-400 mb-4"></i>
            <h5 class="text-lg font-medium text-gray-900 mb-2">{{ __('لا توجد فواتير') }}</h5>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>

    // Select / unselect every draft invoice on the page for bulk issue
    const selectAllDrafts = document.getElementById('selectAllDrafts');
    if (selectAllDrafts) {
        selectAllDrafts.addEventListener('change', function () {
            document.querySelectorAll('.draft-check').forEach(cb => { cb.checked = selectAllDrafts.checked; });
        });
    }
</script>
@endpush

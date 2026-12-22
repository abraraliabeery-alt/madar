@extends('facility.layouts.app')

@section('title', __('تفاصيل القيد المحاسبي #') . $entry->id)

@php
    $referenceTypes = [
        'invoice' => __('فاتورة'),
        'payment' => __('دفعة'),
        'contract' => __('عقد'),
        'commission' => __('عمولة'),
    ];
    $rows = [
        'رقم القيد' => '#' . $entry->id,
        'التاريخ' => $entry->entry_date?->format('Y-m-d'),
        'النوع' => $entry->entry_type === 'debit' ? __('مدين') : __('دائن'),
        'الحساب' => $entry->account ? trim(($entry->account->account_code ?? '') . ' - ' . ($entry->account->account_name ?? ''), ' -') : null,
        'نوع الحساب' => $entry->account_type,
        'الفترة المحاسبية' => $entry->period?->display_name,
        'المرجع' => $entry->reference_type ? (($referenceTypes[$entry->reference_type] ?? $entry->reference_type) . ($entry->reference_id ? ' #' . $entry->reference_id : '')) : null,
        'أنشئ بواسطة' => $entry->createdBy?->name,
        'تاريخ الإنشاء' => $entry->created_at?->format('Y-m-d H:i'),
    ];
@endphp

@section('content')
<div class="w-full px-4 my-6 space-y-6">
    <div class="bg-white rounded-lg shadow-lg p-6">
        <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
            <div>
                <h3 class="text-2xl font-bold text-gray-800">{{ __('تفاصيل القيد المحاسبي #') }}{{ $entry->id }}</h3>
                @if($entry->is_reversed)
                    <span class="inline-flex mt-2 px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('ملغي') }}</span>
                @else
                    <span class="inline-flex mt-2 px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('نشط') }}</span>
                @endif
            </div>
            <div class="flex gap-2">
                @if($entry->canBeReversed())
                    <button type="button" onclick="document.getElementById('reverseModal').classList.remove('hidden')" class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg transition-colors">
                        <i class="fas fa-undo ml-1"></i>{{ __('إلغاء القيد') }}
                    </button>
                @endif
                <a href="{{ route('facility.accounting.entries.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors">
                    <i class="fas fa-arrow-right ml-1"></i>{{ __('رجوع') }}
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <dl class="lg:col-span-2 divide-y divide-gray-100 text-sm border border-gray-200 rounded-lg">
                @foreach($rows as $label => $value)
                    <div class="px-4 py-2 flex justify-between gap-3">
                        <dt class="text-gray-500">{{ \App\Helpers\LanguageHelper::label($label) }}</dt>
                        <dd class="text-gray-900">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
                @if($entry->contract)
                    <div class="px-4 py-2 flex justify-between gap-3">
                        <dt class="text-gray-500">{{ __('العقد') }}</dt>
                        <dd>
                            <a href="{{ route('facility.contracts.show', $entry->contract) }}" class="text-blue-600 hover:text-blue-800">
                                {{ $entry->contract->contract_number ?: 'CON-' . $entry->contract->id }}
                            </a>
                        </dd>
                    </div>
                @endif
            </dl>

            <div class="bg-gray-50 rounded-lg p-4 space-y-3">
                <div class="flex justify-between"><span class="text-gray-500 text-sm">{{ __('المبلغ') }}</span><span class="font-semibold">{{ number_format((float) $entry->amount, 2) }} {{ __('ريال') }}</span></div>
                <div class="flex justify-between">
                    <span class="text-gray-500 text-sm">{{ __('الضريبة') }}{{ $entry->taxRate ? ' (' . ($entry->taxRate->tax_name ?? '') . ')' : '' }}</span>
                    <span class="font-semibold">{{ number_format((float) $entry->tax_amount, 2) }} {{ __('ريال') }}</span>
                </div>
                <div class="flex justify-between border-t border-gray-200 pt-3"><span class="text-gray-700 font-medium">{{ __('الإجمالي') }}</span><span class="font-bold text-primary-600">{{ number_format((float) $entry->amount + (float) $entry->tax_amount, 2) }} {{ __('ريال') }}</span></div>
            </div>
        </div>

        @if($entry->description)
            <div class="mt-6">
                <h5 class="text-sm font-medium text-gray-500 mb-1">{{ __('الوصف') }}</h5>
                <p class="text-gray-800 whitespace-pre-line">{{ \App\Support\GeneratedText::show($entry->description) }}</p>
            </div>
        @endif

        @if($entry->is_reversed)
            <div class="mt-6 bg-red-50 border border-red-200 rounded-lg p-4 text-sm">
                <div class="font-medium text-red-800 mb-1">{{ __('تم إلغاء هذا القيد') }}</div>
                <div class="text-red-700">
                    {{ __('بواسطة:') }} {{ $entry->reversedBy?->name ?? '—' }}
                    @if($entry->reversed_at) — {{ $entry->reversed_at->format('Y-m-d H:i') }} @endif
                </div>
                @if($entry->reversal_reason)
                    <div class="text-red-700 mt-1">{{ __('السبب:') }} {{ $entry->reversal_reason }}</div>
                @endif
            </div>
        @endif
    </div>
</div>

@if($entry->canBeReversed())
<div id="reverseModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-medium text-gray-900">{{ __('إلغاء القيد المحاسبي') }}</h3>
            <button type="button" onclick="document.getElementById('reverseModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('facility.accounting.entries.reverse', $entry) }}">
            @csrf
            <p class="text-sm text-yellow-700 bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4">{{ __('سيتم إنشاء قيد معكوس تلقائيا.') }}</p>
            <label for="reason" class="block text-sm font-medium text-gray-700 mb-2">{{ __('سبب الإلغاء *') }}</label>
            <textarea id="reason" name="reason" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 mb-4" required></textarea>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('reverseModal').classList.add('hidden')" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">{{ __('إلغاء') }}</button>
                <button type="submit" class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">{{ __('تأكيد الإلغاء') }}</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

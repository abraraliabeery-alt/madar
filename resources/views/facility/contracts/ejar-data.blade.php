@extends('facility.layouts.app')

@section('title', __('بيانات توثيق إيجار'))

@php
    $product = $contract->product;
    $tenantName = $contract->tenant?->user?->name ?? $contract->user?->name;
    $tenantPhone = $contract->tenant?->phone ?? $contract->user?->phone ?? $contract->user?->phone_number;
    $tenantNationalId = $contract->tenant?->national_id;
    $owner = $contract->propertyOwner;
    $frequencies = [
        'monthly' => __('شهري'),
        'quarterly' => __('ربع سنوي'),
        'semi_annual' => __('نصف سنوي'),
        'yearly' => __('سنوي'),
        'custom' => __('مخصص'),
    ];
    $sections = [
        'بيانات العقد' => [
            'رقم العقد' => $contract->contract_number ?: 'CON-' . $contract->id,
            'نوع العقد' => $contract->contract_type,
            'تاريخ البداية' => $contract->start_date?->format('Y-m-d'),
            'تاريخ النهاية' => $contract->end_date?->format('Y-m-d'),
            'المدة (بالأشهر)' => $contract->contract_duration_months,
            'قيمة العقد (SAR)' => $contract->total_amount !== null ? number_format((float) $contract->total_amount, 2) : null,
            'مبلغ التأمين (SAR)' => $contract->deposit_amount !== null ? number_format((float) $contract->deposit_amount, 2) : null,
            'دورية السداد' => $frequencies[$contract->payment_frequency] ?? $contract->payment_frequency,
            'عدد الدفعات' => $contract->total_installments,
        ],
        'بيانات العقار' => [
            'العقار' => $product?->getTranslatedTitle(),
            'المدينة' => $product?->city?->name,
            'العنوان' => $product?->address,
        ],
        'بيانات المؤجر' => [
            'الاسم' => $owner?->name ?? $contract->owner?->name ?? $contract->facility?->name,
            'رقم الهوية / السجل' => $owner?->national_id,
            'الجوال' => $owner?->phone ?? $contract->owner?->phone,
            'البريد' => $owner?->email ?? $contract->owner?->email,
        ],
        'بيانات المستأجر' => [
            'الاسم' => $tenantName,
            'رقم الهوية' => $tenantNationalId,
            'الجوال' => $tenantPhone,
            'البريد' => $contract->tenant?->email ?? $contract->user?->email,
        ],
    ];
@endphp

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap justify-between items-center gap-3">
            <div>
                <h3 class="text-2xl font-bold text-gray-800">{{ __('بيانات توثيق العقد في إيجار') }}</h3>
                <p class="text-sm text-gray-500 mt-1">{{ __('انسخ هذه البيانات عند تسجيل العقد في شبكة إيجار، ثم احفظ رقم التوثيق في صفحة العقد.') }}</p>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="copyAllEjar()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg text-sm">
                    <i class="fas fa-copy ml-1"></i>{{ __('نسخ الكل') }}
                </button>
                <a href="{{ route('facility.contracts.show', $contract) }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    <i class="fas fa-arrow-right ml-1"></i>{{ __('رجوع للعقد') }}
                </a>
            </div>
        </div>

        <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-6" id="ejarData">
            @foreach($sections as $heading => $rows)
                <div class="border border-gray-200 rounded-lg">
                    <div class="bg-gray-50 px-4 py-2 font-semibold text-gray-800 rounded-t-lg">{{ \App\Helpers\LanguageHelper::label($heading) }}</div>
                    <dl class="divide-y divide-gray-100 text-sm">
                        @foreach($rows as $label => $value)
                            <div class="px-4 py-2 flex justify-between items-center gap-3 ejar-row" data-label="{{ \App\Helpers\LanguageHelper::label($label) }}" data-value="{{ $value }}">
                                <dt class="text-gray-500">{{ \App\Helpers\LanguageHelper::label($label) }}</dt>
                                <dd class="text-gray-900 flex items-center gap-2">
                                    <span>{{ filled($value) ? $value : '—' }}</span>
                                    @if(filled($value))
                                        <button type="button" class="text-blue-600 hover:text-blue-800" title="{{ __('نسخ') }}" onclick="navigator.clipboard.writeText(this.closest('.ejar-row').dataset.value)">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function copyAllEjar() {
    const lines = [];
    document.querySelectorAll('#ejarData .ejar-row').forEach(row => {
        if (row.dataset.value) lines.push(row.dataset.label + ': ' + row.dataset.value);
    });
    navigator.clipboard.writeText(lines.join('\n'));
}
</script>
@endpush

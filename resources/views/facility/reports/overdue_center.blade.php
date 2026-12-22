@extends('facility.layouts.app')

@section('title', __('مركز المتأخرات'))

@section('content')
<div class="container-fluid">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('مركز المتأخرات') }}</h1>
            <span class="text-muted small">{{ __('كل ما يحتاج متابعة تحصيل في مكان واحد') }}</span>
        </div>
        <div class="badge bg-danger fs-6">{{ __('إجمالي المتأخرات:') }} {{ number_format($totalArrears, 0) }} {{ __('ر.س') }}</div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white fw-bold">
            {{ __('فواتير متأخرة (') }}{{ $overdueInvoices->count() }})
        </div>
        <div class="card-body p-0">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">{{ __('الفاتورة') }}</th>
                        <th>{{ __('العقد') }}</th>
                        <th>{{ __('المستأجر') }}</th>
                        <th>{{ __('العقار') }}</th>
                        <th>{{ __('تاريخ الاستحقاق') }}</th>
                        <th>{{ __('أيام التأخير') }}</th>
                        <th>{{ __('المتبقي') }}</th>
                        <th class="pe-3">{{ __('إجراء') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($overdueInvoices as $invoice)
                        <tr>
                            <td class="ps-3">#{{ $invoice->invoice_number ?? $invoice->id }}</td>
                            <td>
                                @if($invoice->contract)
                                    <a href="{{ route('facility.contracts.show', $invoice->contract) }}">
                                        {{ $invoice->contract->contract_number ?? '#'.$invoice->contract->id }}
                                    </a>
                                @else — @endif
                            </td>
                            <td>{{ $invoice->contract?->tenant?->getTranslatedName() ?? $invoice->contract?->user?->name ?? '—' }}</td>
                            <td class="small">{{ $invoice->contract?->product?->getTranslatedTitle() ?? '—' }}</td>
                            <td>{{ $invoice->due_date?->format('Y-m-d') }}</td>
                            <td><span class="badge bg-danger">{{ $invoice->due_date ? (int) $invoice->due_date->copy()->startOfDay()->diffInDays(today()) : 0 }} {{ __('يوم') }}</span></td>
                            <td class="fw-semibold text-danger">{{ number_format($invoice->remaining_amount, 0) }}</td>
                            <td class="pe-3">
                                @php
                                    $waPhone = preg_replace('/\D/', '', (string) ($invoice->contract?->tenant?->phone ?? ''));
                                    $waText = __('تذكير ودي: فاتورة رقم ') . ($invoice->invoice_number ?? $invoice->id) . __(' بقيمة ') . number_format($invoice->remaining_amount, 0) . __(' متأخرة عن السداد. يرجى التسديد، وشكرا لكم.');
                                    $waUrl = 'https://wa.me/' . ($waPhone !== '' ? $waPhone . '?' : '?') . 'text=' . urlencode($waText);
                                @endphp
                                <a href="{{ $waUrl }}" target="_blank" class="btn btn-sm btn-success" title="{{ __('تذكير عبر واتساب') }}">
                                    <i class="fab fa-whatsapp"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('لا فواتير متأخرة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold">
            {{ __('عقود بدفعة قادمة متأخرة (') }}{{ $overdueContracts->count() }})
        </div>
        <div class="card-body p-0">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">{{ __('العقد') }}</th>
                        <th>{{ __('المستأجر') }}</th>
                        <th>{{ __('العقار') }}</th>
                        <th>{{ __('الدفعة المتأخرة منذ') }}</th>
                        <th>{{ __('أيام التأخير') }}</th>
                        <th class="pe-3">{{ __('قيمة العقد') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($overdueContracts as $contract)
                        <tr>
                            <td class="ps-3">
                                <a href="{{ route('facility.contracts.show', $contract) }}">
                                    {{ $contract->contract_number ?? '#'.$contract->id }}
                                </a>
                            </td>
                            <td>{{ $contract->tenant?->getTranslatedName() ?? $contract->user?->name ?? '—' }}</td>
                            <td class="small">{{ $contract->product?->getTranslatedTitle() ?? '—' }}</td>
                            <td>{{ $contract->next_payment_date?->format('Y-m-d') }}</td>
                            <td><span class="badge bg-warning text-dark">{{ $contract->next_payment_date ? (int) $contract->next_payment_date->copy()->startOfDay()->diffInDays(today()) : 0 }} {{ __('يوم') }}</span></td>
                            <td class="pe-3">{{ number_format($contract->total_amount, 0) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('لا عقود متأخرة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

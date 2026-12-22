@extends('facility.layouts.app')

@section('title', __('مسيّر رواتب') . ' ' . $run->period)

@section('content')
@php
    $statusLabels = ['draft' => __('مسودة'), 'approved' => __('معتمد'), 'paid' => __('مصروف')];
    $missingIban = $run->items->filter(fn ($i) => blank($i->employee?->iban))->count();
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مسيّر رواتب') }} {{ $run->period }}</h1>
            <p class="text-sm">{{ $statusLabels[$run->status] ?? $run->status }} · {{ $run->items->count() }} {{ __('موظف') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('facility.hr.payroll.bank-file', $run) }}" class="btn btn-outline-secondary"><i class="fas fa-download me-1"></i>{{ __('ملف التحويل البنكي') }}</a>
            <a href="{{ route('facility.hr.payroll.wps', $run) }}" class="btn btn-outline-secondary"><i class="fas fa-shield-halved me-1"></i>{{ __('ملف حماية الأجور') }}</a>
            @if($run->status === 'draft')
                <form method="POST" action="{{ route('facility.hr.payroll.status', $run) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('اعتماد المسير؟ بعد الاعتماد لا يعاد احتسابه.')) }})">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="approved">
                    <button class="btn btn-primary"><i class="fas fa-circle-check me-1"></i>{{ __('اعتماد') }}</button>
                </form>
            @elseif($run->status === 'approved')
                <form method="POST" action="{{ route('facility.hr.payroll.status', $run) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="paid">
                    <button class="btn btn-primary"><i class="fas fa-money-bill-transfer me-1"></i>{{ __('تم صرف الرواتب') }}</button>
                </form>
            @endif
        </div>
    </div>

    @include('facility.hr._nav')

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6 text-center">
        <div class="rounded-2xl p-4 tone-faint"><p class="text-xs tone-muted">{{ __('الإجمالي') }}</p><p class="text-xl font-bold tone-fg">{{ number_format($run->total_gross, 2) }}</p></div>
        <div class="rounded-2xl p-4 tone-faint"><p class="text-xs tone-muted">{{ __('الخصومات') }}</p><p class="text-xl font-bold tone-fg">{{ number_format($run->total_deductions, 2) }}</p></div>
        <div class="rounded-2xl p-4 tone-soft"><p class="text-xs">{{ __('الصافي المطلوب تحويله') }}</p><p class="text-xl font-bold">{{ number_format($run->total_net, 2) }} {{ __('ر.س') }}</p></div>
    </div>

    @if($missingIban)
        <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm"><i class="fas fa-triangle-exclamation ml-1"></i>{{ $missingIban }} {{ __('موظف بدون آيبان — أكمل بياناتهم قبل رفع ملف التحويل للبنك.') }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr>
                    <th>{{ __('الموظف') }}</th>
                    <th>{{ __('الأساسي') }}</th>
                    <th>{{ __('البدلات') }}</th>
                    <th>{{ __('إضافي') }}</th>
                    <th>{{ __('أيام الغياب') }}</th>
                    <th>{{ __('خصم الغياب') }}</th>
                    <th>{{ __('الصافي') }}</th>
                    <th>{{ __('الآيبان') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($run->items as $item)
                    <tr>
                        <td>@if($item->employee)<a href="{{ route('facility.hr.employees.show', $item->employee) }}" class="font-semibold">{{ $item->employee->name }}</a>@else — @endif</td>
                        <td>{{ number_format($item->basic_salary, 2) }}</td>
                        <td>{{ number_format($item->allowances, 2) }}</td>
                        <td>{{ number_format($item->overtime, 2) }}</td>
                        <td class="{{ $item->absent_days ? 'tone-text font-bold' : '' }}">{{ $item->absent_days }}</td>
                        <td>{{ number_format($item->absence_deduction, 2) }}</td>
                        <td class="font-bold tone-text">{{ number_format($item->net_salary, 2) }}</td>
                        <td dir="ltr" class="text-xs {{ blank($item->employee?->iban) ? 'tone-text font-bold' : 'tone-muted' }}">{{ $item->employee?->iban ?: __('ناقص') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>{{ __('الإجمالي') }}</td>
                    <td>{{ number_format($run->items->sum('basic_salary'), 2) }}</td>
                    <td>{{ number_format($run->items->sum('allowances'), 2) }}</td>
                    <td>{{ number_format($run->items->sum('overtime'), 2) }}</td>
                    <td>{{ $run->items->sum('absent_days') }}</td>
                    <td>{{ number_format($run->items->sum('absence_deduction'), 2) }}</td>
                    <td>{{ number_format($run->total_net, 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection

@extends('facility.layouts.app')

@section('title', __('سلامة القيود'))

@php $fmt = fn ($v) => number_format((float) $v, 2); @endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('تقرير سلامة القيود') }}</h1>
        <p class="text-sm">{{ __('يتحقق أن كل قيد في الدفتر متوازن (المدين = الدائن)، وأن كل سطر له حساب ورأس قيد.') }}</p>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        @foreach([
            [__('عدد القيود'), $report['journals'], false],
            [__('إجمالي المدين'), $fmt($report['total_debit']), false],
            [__('إجمالي الدائن'), $fmt($report['total_credit']), false],
            [__('فرق الدفتر'), $fmt($report['difference']), abs($report['difference']) >= 0.01],
            [__('قيود غير متوازنة'), $report['unbalanced']->count(), $report['unbalanced']->isNotEmpty()],
        ] as [$label, $value, $bad])
            <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ $label }}</div><div class="text-xl font-bold {{ $bad ? 'text-red-600' : '' }}">{{ $value }}</div></div>
        @endforeach
    </div>

    @if($report['without_account'] > 0)
        <div class="alert alert-warning mb-4">{{ __('أسطر بدون حساب في الدليل') }}: {{ $report['without_account'] }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('رقم القيد') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('البيان') }}</th><th>{{ __('الأسطر') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th><th>{{ __('الفرق') }}</th></tr></thead>
            <tbody>
            @forelse($report['unbalanced'] as $r)
                <tr>
                    <td>@if($r->journal)<a href="{{ route('facility.accounting.journals.show', $r->journal) }}">{{ $r->journal->number }}</a>@else{{ __('بدون رأس') }}@endif</td>
                    <td>{{ $r->entry_date }}</td>
                    <td class="text-xs">{{ \App\Support\GeneratedText::show($r->journal?->description) }}</td>
                    <td>{{ $r->lines }}</td>
                    <td>{{ $fmt($r->debit) }}</td>
                    <td>{{ $fmt($r->credit) }}</td>
                    <td class="font-bold text-red-600">{{ $fmt($r->difference) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center py-6"><i class="fas fa-circle-check tone-text me-1"></i>{{ __('كل القيود متوازنة.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

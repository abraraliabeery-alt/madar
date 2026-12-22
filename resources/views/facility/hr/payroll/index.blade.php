@extends('facility.layouts.app')

@section('title', __('مسير الرواتب'))

@section('content')
@php $statusLabels = ['draft' => __('مسودة'), 'approved' => __('معتمد'), 'paid' => __('مصروف')]; @endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مسير الرواتب') }}</h1>
            <p class="text-sm">{{ __('يحتسب من رواتب الموظفين وحضورهم: خصم الغياب وإضافة الساعات الإضافية (150%)') }}</p>
        </div>
        <a href="{{ route('facility.hr.payroll.wps-settings') }}" class="btn btn-outline-secondary"><i class="fas fa-shield-halved me-1"></i>{{ __('إعدادات حماية الأجور') }}</a>
    </div>

    @include('facility.hr._nav')

    <form method="POST" action="{{ route('facility.hr.payroll.generate') }}" class="bg-white rounded-lg shadow-sm p-4 mb-6 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        @csrf
        <div><label>{{ __('الشهر') }}</label><input type="month" name="period" value="{{ now()->format('Y-m') }}" class="w-full" required></div>
        <div class="md:col-span-2 text-sm tone-muted">{{ __('إذا كان المسير مسودة يعاد احتسابه، أما المعتمد فلا يتغير.') }}</div>
        <div><button class="btn btn-primary w-full"><i class="fas fa-calculator me-1"></i>{{ __('احتساب المسير') }}</button></div>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr>
                    <th>{{ __('الشهر') }}</th>
                    <th>{{ __('عدد الموظفين') }}</th>
                    <th>{{ __('الإجمالي') }}</th>
                    <th>{{ __('الخصومات') }}</th>
                    <th>{{ __('الصافي') }}</th>
                    <th>{{ __('الحالة') }}</th>
                    <th>{{ __('الإجراءات') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($runs as $run)
                    <tr>
                        <td class="font-semibold">{{ $run->period }}</td>
                        <td>{{ $run->items_count }}</td>
                        <td>{{ number_format($run->total_gross, 2) }}</td>
                        <td>{{ number_format($run->total_deductions, 2) }}</td>
                        <td class="font-bold tone-text">{{ number_format($run->total_net, 2) }}</td>
                        <td><span class="px-2 py-0.5 rounded-full text-xs {{ $run->status === 'draft' ? 'tone-outline' : 'tone-soft' }}">{{ $statusLabels[$run->status] ?? $run->status }}</span></td>
                        <td>
                            <a href="{{ route('facility.hr.payroll.show', $run) }}" title="{{ __('عرض') }}"><i class="fas fa-eye"></i></a>
                            <a href="{{ route('facility.hr.payroll.bank-file', $run) }}" title="{{ __('ملف التحويل البنكي') }}"><i class="fas fa-download"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center tone-muted py-6">{{ __('لا توجد مسيرات بعد. اختر الشهر واضغط احتساب.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

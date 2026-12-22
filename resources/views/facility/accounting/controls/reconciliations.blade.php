@extends('facility.layouts.app')

@section('title', __('التسوية البنكية'))

@php $fmt = fn ($v) => number_format((float) $v, 2); @endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('التسوية البنكية') }}</h1>
        <p class="text-sm">{{ __('طابق رصيد كشف البنك مع دفاترك: حدد الحركات التي ظهرت في الكشف، وسجل الرسوم البنكية، وتأكد أن الفرق صفر.') }}</p>
    </div>

    @if($accounts->isEmpty())
        <div class="rounded-2xl tone-soft p-5 text-sm"><i class="fas fa-circle-info ml-1"></i>{{ __('لا توجد حسابات نقدية أو بنكية في دليل الحسابات.') }}
            <a href="{{ route('facility.accounting.setup') }}" class="font-bold">{{ __('إعداد المحاسبة') }}</a></div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-8">
        @foreach($accounts as $row)
            <div class="bg-white rounded-lg shadow-sm p-5">
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <h2 class="font-semibold"><i class="fas {{ $row->account->account_code === '1100' ? 'fa-cash-register' : 'fa-building-columns' }} ml-1 tone-text"></i>{{ $row->account->account_code }} — {{ $row->account->account_name ?: $row->account->account_name_ar }}</h2>
                        <p class="text-xs tone-muted">
                            @if($row->last){{ __('آخر تسوية') }}: {{ $row->last->statement_date->format('Y-m-d') }}@else{{ __('لم تتم تسوية من قبل') }}@endif
                        </p>
                    </div>
                    @if($row->pending)<span class="px-2 py-0.5 rounded-full text-xs tone-soft">{{ $row->pending }} {{ __('حركة غير مطابقة') }}</span>@endif
                </div>
                <div class="grid grid-cols-2 gap-3 mb-4">
                    <div class="tone-faint rounded-lg p-3"><p class="text-[11px] tone-muted">{{ __('الرصيد الدفتري اليوم') }}</p><p class="font-bold">{{ $fmt($row->book) }}</p></div>
                    <div class="tone-faint rounded-lg p-3"><p class="text-[11px] tone-muted">{{ __('الرصيد المطابق مع البنك') }}</p><p class="font-bold">{{ $fmt($row->reconciled) }}</p></div>
                </div>
                @if($row->draft)
                    <a href="{{ route('facility.accounting.reconciliations.show', $row->draft) }}" class="btn btn-primary"><i class="fas fa-arrow-left me-1"></i>{{ __('أكمل التسوية المفتوحة') }} ({{ $row->draft->statement_date->format('Y-m-d') }})</a>
                @else
                    <form method="POST" action="{{ route('facility.accounting.reconciliations.start') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                        @csrf
                        <input type="hidden" name="account_id" value="{{ $row->account->id }}">
                        <div><label>{{ __('تاريخ الكشف') }}</label><input type="date" name="statement_date" value="{{ now()->toDateString() }}" required class="w-full"></div>
                        <div><label>{{ __('رصيد الكشف') }}</label><input type="number" step="0.01" name="statement_balance" required class="w-full"></div>
                        <div><button class="btn btn-primary w-full"><i class="fas fa-scale-balanced me-1"></i>{{ __('ابدأ التسوية') }}</button></div>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    @if($history->isNotEmpty())
        <h2 class="text-sm font-semibold mb-3"><i class="fas fa-clock-rotate-left ml-1 tone-text"></i>{{ __('سجل التسويات') }}</h2>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('تاريخ الكشف') }}</th><th>{{ __('رصيد الكشف') }}</th><th>{{ __('الرصيد الدفتري') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
                <tbody>
                    @foreach($history as $h)
                        <tr>
                            <td>{{ $h->account?->account_code }} — {{ $h->account?->account_name }}</td>
                            <td>{{ $h->statement_date->format('Y-m-d') }}</td>
                            <td>{{ $fmt($h->statement_balance) }}</td>
                            <td>{{ $fmt($h->book_balance) }}</td>
                            <td><span class="px-2 py-0.5 rounded-full text-xs {{ $h->status === 'completed' ? 'tone-soft' : 'tone-outline' }}">{{ $h->status === 'completed' ? __('مكتملة') : __('مسودة') }}</span></td>
                            <td><a href="{{ route('facility.accounting.reconciliations.show', $h) }}" title="{{ __('عرض') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

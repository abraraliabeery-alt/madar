@extends('facility.layouts.app')

@section('title', __('financial.contracts_report'))

@section('content')
<div class="w-full px-4 my-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('financial.contracts_report') }}</h1>
            <p class="text-gray-600">{{ __('financial.contracts_report_desc') }}</p>
        </div>
        <a href="{{ route('facility.financial.index') }}" class="bg-gray-100 hover:bg-gray-200 text-gray-800 px-4 py-2 rounded-lg transition-colors">
            <i class="fas fa-arrow-right ml-1"></i> {{ __('financial.reports') }}
        </a>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow border border-gray-200 p-4 mb-6 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('financial.start_date') }}</label>
            <input type="date" name="start_date" value="{{ $startDate->format('Y-m-d') }}" class="border border-gray-300 rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('financial.end_date') }}</label>
            <input type="date" name="end_date" value="{{ $endDate->format('Y-m-d') }}" class="border border-gray-300 rounded-lg px-3 py-2">
        </div>
        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg transition-colors">{{ __('financial.apply') }}</button>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow border border-gray-200 p-5 text-center">
            <h4 class="text-2xl font-bold text-gray-900">{{ number_format($report['total_contracts']) }}</h4>
            <p class="text-sm text-gray-600">{{ __('financial.contracts') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow border border-gray-200 p-5 text-center">
            <h4 class="text-2xl font-bold text-blue-600">{{ number_format($report['total_value'], 2) }}</h4>
            <p class="text-sm text-gray-600">{{ __('financial.total_contracts_value') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow border border-gray-200 p-5 text-center">
            <h4 class="text-2xl font-bold text-green-600">{{ number_format($report['fully_paid']) }}</h4>
            <p class="text-sm text-gray-600">{{ __('financial.fully_paid') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow border border-gray-200 p-5 text-center">
            <h4 class="text-2xl font-bold text-yellow-600">{{ number_format($report['partially_paid']) }}</h4>
            <p class="text-sm text-gray-600">{{ __('financial.partially_paid') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow border border-gray-200 p-5 text-center">
            <h4 class="text-2xl font-bold text-red-600">{{ number_format($report['unpaid']) }}</h4>
            <p class="text-sm text-gray-600">{{ __('financial.unpaid') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white rounded-lg shadow border border-gray-200 p-6">
            <h3 class="font-semibold text-gray-800 mb-4">{{ __('financial.contracts_by_type') }}</h3>
            <div class="space-y-3">
                @forelse($report['by_type'] as $type => $row)
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">{{ $type ?: __('financial.uncategorized') }} ({{ $row['count'] }})</span>
                        <span class="font-semibold">{{ number_format($row['value'], 2) }}</span>
                    </div>
                @empty
                    <p class="text-gray-400 text-center">{{ __('financial.no_data') }}</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-lg shadow border border-gray-200 p-6">
            <h3 class="font-semibold text-gray-800 mb-4">{{ __('financial.contracts_by_status') }}</h3>
            <div class="space-y-3">
                @forelse($report['by_status'] as $status => $row)
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">{{ $status }} ({{ $row['count'] }})</span>
                        <span class="font-semibold">{{ number_format($row['value'], 2) }}</span>
                    </div>
                @empty
                    <p class="text-gray-400 text-center">{{ __('financial.no_data') }}</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="font-semibold text-gray-800">{{ __('financial.contracts') }} ({{ $report['contracts']->count() }})</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.contract_number') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.product') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.customer') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.type') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.amount') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.paid_amount') }}</th>
                        <th class="px-6 py-3 text-right text-gray-600">{{ __('financial.status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($report['contracts'] as $contract)
                        <tr>
                            <td class="px-6 py-3 font-semibold">{{ $contract->contract_number ?? '#'.$contract->id }}</td>
                            <td class="px-6 py-3">{{ $contract->product?->name ?? '—' }}</td>
                            <td class="px-6 py-3">{{ $contract->user?->name ?? '—' }}</td>
                            <td class="px-6 py-3">{{ $contract->contract_type ? (__('enums.contract_type.' . $contract->contract_type) !== 'enums.contract_type.' . $contract->contract_type ? __('enums.contract_type.' . $contract->contract_type) : $contract->contract_type) : '—' }}</td>
                            <td class="px-6 py-3">{{ number_format($contract->total_amount, 2) }}</td>
                            <td class="px-6 py-3 text-green-600">{{ number_format($contract->getTotalPaidAmount(), 2) }}</td>
                            <td class="px-6 py-3">
                                <span class="px-2 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">{{ __('enums.contract_status.' . $contract->status) !== 'enums.contract_status.' . $contract->status ? __('enums.contract_status.' . $contract->status) : $contract->status }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-6 py-8 text-center text-gray-400">{{ __('financial.no_contracts_period') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

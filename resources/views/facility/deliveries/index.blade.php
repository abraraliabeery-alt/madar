@extends('facility.layouts.app')

@section('title', __('إذونات التسليم'))

@php
    $labels = \App\Models\DeliveryNote::STATUSES;
    $colors = ['draft' => 'bg-gray-100 text-gray-700', 'dispatched' => 'bg-blue-100 text-blue-800', 'delivered' => 'bg-green-100 text-green-800', 'cancelled' => 'bg-red-100 text-red-800'];
    $canCreate = \App\Support\FacilityAccess::can(auth()->user(), 'deliveries.manage');
@endphp

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('إذونات التسليم') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('إيصالات خروج المنتجات من المصنع إلى العميل') }}</p>
        </div>
        @if($canCreate)
            <a href="{{ route('facility.deliveries.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ إذن تسليم') }}</a>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route('facility.deliveries.index') }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') ? 'bg-white border border-gray-200' : 'bg-indigo-600 text-white' }}">{{ __('الكل') }} ({{ $counts->sum() }})</a>
        @foreach($labels as $key => $label)
            @if(($counts[$key] ?? 0) > 0)
                <a href="{{ route('facility.deliveries.index', ['status' => $key]) }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200' }}">{{ __($label) }} ({{ $counts[$key] }})</a>
            @endif
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 flex gap-4 items-end">
        <div class="flex-1">
            <label class="block text-xs text-gray-500 mb-1">{{ __('بحث') }}</label>
            <input type="text" name="search" value="{{ request('search') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="{{ __('رقم الإذن أو العميل') }}">
        </div>
        <button type="submit" class="bg-indigo-600 text-white px-6 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('بحث') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الرقم') }}</th>
                    <th class="px-4 py-3">{{ __('العميل') }}</th>
                    <th class="px-4 py-3">{{ __('أمر العمل') }}</th>
                    <th class="px-4 py-3">{{ __('البنود') }}</th>
                    <th class="px-4 py-3">{{ __('السائق') }}</th>
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($notes as $n)
                    <tr>
                        <td class="px-4 py-3 font-mono">{{ $n->number }}</td>
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $n->client_name ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $n->workOrder?->number ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $n->items->count() }}</td>
                        <td class="px-4 py-3">{{ $n->driver_name ?: '—' }}@if($n->vehicle_no) · <span dir="ltr">{{ $n->vehicle_no }}</span>@endif</td>
                        <td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs {{ $colors[$n->status] ?? 'bg-gray-100' }}">{{ $n->statusLabel() }}</span></td>
                        <td class="px-4 py-3"><a href="{{ route('facility.deliveries.show', $n) }}" class="text-indigo-600 hover:underline text-xs">{{ __('عرض') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">{{ __('لا توجد إذونات تسليم بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $notes->links() }}</div>
</div>
@endsection

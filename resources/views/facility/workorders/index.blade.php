@extends('facility.layouts.app')

@section('title', __('أوامر العمل'))

@php
    $labels = \App\Models\WorkOrder::STATUSES;
    $colors = ['draft' => 'bg-gray-100 text-gray-700', 'released' => 'bg-blue-100 text-blue-800', 'in_production' => 'bg-indigo-100 text-indigo-800', 'quality_check' => 'bg-yellow-100 text-yellow-800', 'completed' => 'bg-green-100 text-green-800', 'delivered' => 'bg-gray-200 text-gray-600', 'cancelled' => 'bg-red-100 text-red-800'];
    $canCreate = \App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit');
@endphp

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('أوامر العمل') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('أوامر الإنتاج داخل المصنع: من الإصدار إلى الجودة والتسليم') }}</p>
        </div>
        @if($canCreate)
            <a href="{{ route('facility.workorders.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ أمر عمل') }}</a>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route('facility.workorders.index') }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') ? 'bg-white border border-gray-200' : 'bg-indigo-600 text-white' }}">{{ __('الكل') }} ({{ $counts->sum() }})</a>
        @foreach($labels as $key => $label)
            @if(($counts[$key] ?? 0) > 0)
                <a href="{{ route('facility.workorders.index', ['status' => $key]) }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200' }}">{{ __($label) }} ({{ $counts[$key] }})</a>
            @endif
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <div>
            <label class="block text-xs text-gray-500 mb-1">{{ __('بحث') }}</label>
            <input type="text" name="search" value="{{ request('search') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="{{ __('رقم أو عنوان أو عميل') }}">
        </div>
        <x-custom-fields-filters :fields="$cfFields" />
        <div><button type="submit" class="w-full bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('بحث') }}</button></div>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الرقم') }}</th>
                    <th class="px-4 py-3">{{ __('أمر العمل') }}</th>
                    <th class="px-4 py-3">{{ __('العميل') }}</th>
                    <th class="px-4 py-3">{{ __('الاستحقاق') }}</th>
                    <th class="px-4 py-3">{{ __('الإنجاز') }}</th>
                    @foreach($cfColumns as $col)<th class="px-4 py-3">{{ $col->getTranslatedName() }}</th>@endforeach
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($orders as $o)
                    <tr>
                        <td class="px-4 py-3 font-mono">{{ $o->number }}</td>
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $o->title }}@if($o->priority === 'urgent') <span class="text-xs text-red-600">{{ __(\App\Models\WorkOrder::PRIORITIES['urgent']) }}</span>@endif</td>
                        <td class="px-4 py-3">{{ $o->client_name ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $o->due_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $o->progress() }}%</td>
                        @foreach($cfColumns as $col)<td class="px-4 py-3">{{ ($cfValues->get($o->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                        <td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs {{ $colors[$o->status] ?? 'bg-gray-100' }}">{{ $o->statusLabel() }}</span></td>
                        <td class="px-4 py-3"><a href="{{ route('facility.workorders.show', $o) }}" class="text-indigo-600 hover:underline text-xs">{{ __('عرض') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 7 + $cfColumns->count() }}" class="px-4 py-8 text-center text-gray-400">{{ __('لا توجد أوامر عمل بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>
</div>
@endsection

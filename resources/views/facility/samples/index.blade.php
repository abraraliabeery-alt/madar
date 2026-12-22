@extends('facility.layouts.app')

@section('title', __('طلبات العينات'))

@php
    $labels = \App\Models\SampleOrder::STATUSES;
    $colors = ['draft' => 'bg-gray-100 text-gray-700', 'pending_finance' => 'bg-yellow-100 text-yellow-800', 'sent_to_factory' => 'bg-blue-100 text-blue-800', 'in_progress' => 'bg-indigo-100 text-indigo-800', 'ready' => 'bg-teal-100 text-teal-800', 'handed_to_sales' => 'bg-cyan-100 text-cyan-800', 'presented' => 'bg-purple-100 text-purple-800', 'approved' => 'bg-green-100 text-green-800', 'needs_change' => 'bg-orange-100 text-orange-800', 'rework' => 'bg-orange-100 text-orange-800', 'rejected' => 'bg-red-100 text-red-800', 'closed' => 'bg-gray-200 text-gray-600'];
    $canCreate = \App\Support\FacilityAccess::can(auth()->user(), 'samples.edit');
@endphp

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('طلبات العينات') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('من الطلب إلى المصنع إلى اعتماد العميل') }}</p>
        </div>
        @if($canCreate)
            <a href="{{ route('facility.samples.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ طلب عينة') }}</a>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route('facility.samples.index') }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') ? 'bg-white border border-gray-200' : 'bg-indigo-600 text-white' }}">{{ __('الكل') }} ({{ $counts->sum() }})</a>
        @foreach($labels as $key => $label)
            @if(($counts[$key] ?? 0) > 0)
                <a href="{{ route('facility.samples.index', ['status' => $key]) }}" class="px-3 py-1.5 rounded-full text-xs {{ request('status') === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200' }}">{{ __($label) }} ({{ $counts[$key] }})</a>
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
                    <th class="px-4 py-3">{{ __('العينة') }}</th>
                    <th class="px-4 py-3">{{ __('العميل') }}</th>
                    <th class="px-4 py-3">{{ __('الاستحقاق') }}</th>
                    @foreach($cfColumns as $col)<th class="px-4 py-3">{{ $col->getTranslatedName() }}</th>@endforeach
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($samples as $s)
                    <tr>
                        <td class="px-4 py-3 font-mono">{{ $s->number }}</td>
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $s->title }}</td>
                        <td class="px-4 py-3">{{ $s->client_name ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $s->due_date?->format('Y-m-d') ?? '—' }}</td>
                        @foreach($cfColumns as $col)<td class="px-4 py-3">{{ ($cfValues->get($s->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                        <td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs {{ $colors[$s->status] ?? 'bg-gray-100' }}">{{ $s->statusLabel() }}</span></td>
                        <td class="px-4 py-3"><a href="{{ route('facility.samples.show', $s) }}" class="text-indigo-600 hover:underline text-xs">{{ __('عرض') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 6 + $cfColumns->count() }}" class="px-4 py-8 text-center text-gray-400">{{ __('لا توجد طلبات عينات بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $samples->links() }}</div>
</div>
@endsection

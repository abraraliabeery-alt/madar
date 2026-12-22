@extends('facility.layouts.app')

@section('title', __('التصنيع الخارجي'))

@php $badge = fn ($s) => match($s) { 'sent' => 'bg-blue-50 text-blue-700', 'accepted' => 'bg-indigo-50 text-indigo-700', 'rejected' => 'bg-red-50 text-red-700', 'in_production' => 'bg-amber-50 text-amber-700', 'ready' => 'bg-teal-50 text-teal-700', 'delivered' => 'bg-green-50 text-green-700', 'cancelled' => 'bg-gray-100 text-gray-500', default => 'bg-gray-100 text-gray-600' }; @endphp

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">{{ __('التصنيع الخارجي') }}</h1>
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit'))
            <a href="{{ route('facility.external-orders.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ طلب تصنيع خارجي') }}</a>
        @endif
    </div>

    <div class="flex gap-2 mb-5">
        <a href="{{ route('facility.external-orders.index', ['tab' => 'inbox']) }}" class="px-4 py-2 rounded-lg text-sm {{ $tab === 'inbox' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600' }}">
            {{ __('وارد (طلبات لمصنعي)') }} @if($newCount)<span class="mr-1 px-1.5 rounded bg-red-500 text-white text-xs">{{ $newCount }}</span>@endif
        </a>
        <a href="{{ route('facility.external-orders.index', ['tab' => 'outbox']) }}" class="px-4 py-2 rounded-lg text-sm {{ $tab === 'outbox' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600' }}">{{ __('صادر (طلباتي لمصانع أخرى)') }}</a>
    </div>

    @php $rows = $tab === 'inbox' ? $incoming : $outgoing; @endphp
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الرقم') }}</th>
                    <th class="px-4 py-3">{{ $tab === 'inbox' ? __('الطالب') : __('المصنع') }}</th>
                    <th class="px-4 py-3">{{ __('العنوان') }}</th>
                    <th class="px-4 py-3">{{ __('البنود') }}</th>
                    <th class="px-4 py-3">{{ __('المبلغ المتفق عليه') }}</th>
                    <th class="px-4 py-3">{{ __('الاستحقاق') }}</th>
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $o)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a class="text-indigo-600 hover:underline font-semibold" href="{{ route('facility.external-orders.show', $o) }}">{{ $o->number }}</a></td>
                        <td class="px-4 py-3">{{ $tab === 'inbox' ? $o->requester?->name : $o->partner?->name }}</td>
                        <td class="px-4 py-3">{{ $o->title }}</td>
                        <td class="px-4 py-3">{{ count($o->items ?? []) }}</td>
                        <td class="px-4 py-3">{{ $o->agreed_total !== null ? number_format((float) $o->agreed_total, 2) . ' ' . __('ر.س') : '—' }}</td>
                        <td class="px-4 py-3">{{ $o->due_date?->toDateString() ?? '—' }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs {{ $badge($o->status) }}">{{ $o->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">{{ $tab === 'inbox' ? __('لا طلبات واردة') : __('لا طلبات صادرة') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($rows) {{ $rows->links() }} @endif
</div>
@endsection

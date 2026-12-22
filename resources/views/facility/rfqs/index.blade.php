@extends('facility.layouts.app')

@section('title', __('طلبات عروض الأسعار'))

@section('content')
<div class="p-4 md:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('طلبات عروض الأسعار') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('أرسل نفس البنود لعدة موردين، قارن عروضهم، ثم رس على أفضلها كأمر شراء') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('facility.suppliers.index') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('سجل الموردين') }}</a>
            @if(\App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit'))
            <a href="{{ route('facility.rfqs.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ طلب عروض جديد') }}</a>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4 text-sm">
        <a href="{{ route('facility.rfqs.index') }}" class="px-3 py-1 rounded-full {{ request('status') ? 'bg-gray-100' : 'bg-indigo-600 text-white' }}">{{ __('الكل') }}</a>
        @foreach(\App\Models\SupplierRfq::STATUSES as $k => $label)
        <a href="{{ route('facility.rfqs.index', ['status' => $k]) }}" class="px-3 py-1 rounded-full {{ request('status') === $k ? 'bg-indigo-600 text-white' : 'bg-gray-100' }}">{{ __($label) }}</a>
        @endforeach
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الرقم') }}</th>
                    <th class="px-4 py-3">{{ __('العنوان') }}</th>
                    <th class="px-4 py-3">{{ __('المشروع') }}</th>
                    <th class="px-4 py-3">{{ __('البنود') }}</th>
                    <th class="px-4 py-3">{{ __('العروض') }}</th>
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rfqs as $rfq)
                <tr>
                    <td class="px-4 py-3"><a href="{{ route('facility.rfqs.show', $rfq) }}" class="text-indigo-600 hover:underline">{{ $rfq->number }}</a></td>
                    <td class="px-4 py-3">{{ $rfq->title }}</td>
                    <td class="px-4 py-3">{{ $rfq->project ? (($rfq->project->translations->firstWhere('locale', app()->getLocale()) ?? $rfq->project->translations->first())?->title ?? '#' . $rfq->project->id) : '—' }}</td>
                    <td class="px-4 py-3">{{ $rfq->items_count }}</td>
                    <td class="px-4 py-3">{{ $rfq->quotes_count }}</td>
                    <td class="px-4 py-3">{{ $rfq->statusLabel() }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">{{ __('لا توجد طلبات عروض بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rfqs->links() }}</div>
</div>
@endsection

@extends('facility.layouts.app')

@section('title', __('المشتريات وأوامر التوريد'))

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('المشتريات وأوامر التوريد') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('أوامر الشراء من الموردين والمصانع ومقاولي الباطن') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('facility.suppliers.index') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('سجل الموردين') }}</a>
            <a href="{{ route('facility.rfqs.index') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('طلبات عروض الأسعار') }}</a>
            <a href="{{ route('facility.procurement.inventory') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('المخزون') }}</a>
            <a href="{{ route('facility.procurement.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ أمر شراء جديد') }}</a>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('مسودة') }}</p><p class="text-xl font-bold text-gray-700">{{ $stats['draft'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('مرسل للمورد') }}</p><p class="text-xl font-bold text-blue-600">{{ $stats['sent'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('مفوتر') }}</p><p class="text-xl font-bold text-green-600">{{ $stats['invoiced'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('مدفوع') }}</p><p class="text-xl font-bold text-emerald-700">{{ $stats['paid'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('إجمالي المشتريات') }}</p><p class="text-xl font-bold text-indigo-600">{{ number_format($stats['value']) }}</p></div>
    </div>


    @if($cfFields->isNotEmpty())
    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        <x-custom-fields-filters :fields="$cfFields" />
        <div><button type="submit" class="w-full bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('بحث') }}</button></div>
    </form>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('المرجع') }}</th>
                    <th class="px-4 py-3">{{ __('العنوان') }}</th>
                    <th class="px-4 py-3">{{ __('المورد') }}</th>
                    <th class="px-4 py-3">{{ __('المشروع') }}</th>
                    <th class="px-4 py-3">{{ __('البنود') }}</th>
                    <th class="px-4 py-3">{{ __('الإجمالي') }}</th>
                    @foreach($cfColumns as $col)<th class="px-4 py-3">{{ $col->getTranslatedName() }}</th>@endforeach
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @php $colors = ['draft'=>'bg-gray-100 text-gray-600','sent'=>'bg-blue-100 text-blue-700','accepted'=>'bg-green-100 text-green-700','invoiced'=>'bg-emerald-100 text-emerald-700','paid'=>'bg-teal-100 text-teal-700','cancelled'=>'bg-red-100 text-red-600'];
                $labels = ['draft'=>__('مسودة'),'sent'=>__('مرسل'),'accepted'=>__('مقبول'),'invoiced'=>__('مفوتر'),'paid'=>__('مدفوع'),'cancelled'=>__('ملغي')]; @endphp
                @forelse($orders as $order)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono">{{ $order->reference }}</td>
                    <td class="px-4 py-3 font-semibold text-gray-800">{{ $order->title() }}</td>
                    <td class="px-4 py-3">@if($order->supplier_display_name){{ $order->supplier_display_name }}@else<span class="text-red-700">{{ __('بدون مورد') }}</span>@endif</td>
                    <td class="px-4 py-3">@if($order->product)<a href="{{ route('facility.projects.show', $order->product) }}" class="text-teal-700 hover:underline">{{ ($order->product->translations->firstWhere('locale', app()->getLocale()) ?? $order->product->translations->first())?->title ?? (__('مشروع #') . $order->product->id) }}</a>@else<span class="text-gray-400">—</span>@endif</td>
                    <td class="px-4 py-3">{{ $order->items->count() }}</td>
                    <td class="px-4 py-3 font-semibold">{{ number_format($order->total, 2) }}</td>
                    @foreach($cfColumns as $col)<td class="px-4 py-3">{{ ($cfValues->get($order->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                    <td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs {{ $colors[$order->status] ?? 'bg-gray-100' }}">{{ $labels[$order->status] ?? $order->status }}</span></td>
                    <td class="px-4 py-3"><a href="{{ route('facility.procurement.show', $order) }}" class="text-indigo-600 hover:underline text-xs">{{ __('عرض') }}</a></td>
                </tr>
                @empty
                <tr><td colspan="{{ 8 + $cfColumns->count() }}" class="px-4 py-8 text-center text-gray-400">{{ __('لا توجد أوامر شراء بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>
</div>
@endsection

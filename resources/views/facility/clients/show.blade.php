@extends('facility.layouts.app')

@section('title', $client->name)

@php
    $fmt = fn ($n) => number_format((float) $n, 2) . ' ' . __('ر.س');
    $badge = fn ($s) => 'px-2 py-0.5 rounded-full text-xs bg-gray-100';
@endphp

@section('content')
<div class="p-6 max-w-6xl space-y-6">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $client->name }} <x-audit-link :model="$client" class="text-xs font-normal ms-2" /></h1>
            <div class="text-sm text-gray-500 mt-1 space-x-3 space-x-reverse">
                @if($client->phone)<bdi dir="ltr">{{ $client->phone }}</bdi>@endif
                @if($client->email)<bdi dir="ltr">{{ $client->email }}</bdi>@endif
                @if($client->contact_person)<span>{{ $client->contact_person }}</span>@endif
                @if($client->address)<span>{{ $client->address }}</span>@endif
            </div>
            <div class="text-xs text-gray-400 mt-1 space-x-3 space-x-reverse">
                @if($client->tax_number)<span>{{ __('ر.ض') }}: <bdi dir="ltr">{{ $client->tax_number }}</bdi></span>@endif
                @if($client->commercial_register_number)<span>{{ __('س.ت') }}: <bdi dir="ltr">{{ $client->commercial_register_number }}</bdi></span>@endif
                @if($client->user)<span class="text-indigo-500">{{ __('حساب منصة') }}: {{ $client->user->name }}</span>@endif
            </div>
        </div>
        <div class="flex gap-2">
            @if(\App\Support\FacilityAccess::can(auth()->user(), 'clients.manage'))
                <a href="{{ route('facility.clients.edit', $client) }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold hover:bg-gray-50">{{ __('تعديل') }}</a>
            @endif
            <a href="{{ route('facility.clients.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('القائمة') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs text-gray-500">{{ __('إجمالي العقود') }}</div><div class="text-lg font-bold">{{ $fmt($totals['contracts']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs text-gray-500">{{ __('المفوتر') }}</div><div class="text-lg font-bold">{{ $fmt($totals['invoiced']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs text-gray-500">{{ __('المحصل') }}</div><div class="text-lg font-bold text-green-700">{{ $fmt($totals['paid']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs text-gray-500">{{ __('المتبقي عليه') }}</div><div class="text-lg font-bold {{ $totals['outstanding'] > 0 ? 'text-red-600' : '' }}">{{ $fmt($totals['outstanding']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs text-gray-500">{{ __('أوامر العمل') }}</div><div class="text-lg font-bold">{{ $totals['work_orders'] }}</div></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('العقود') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($contracts as $c)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.contracts.show', $c) }}">{{ $c->contract_number ?? ('#' . $c->id) }}</a></td>
                            <td class="py-2"><span class="{{ $badge($c->status) }}">{{ $c->status }}</span></td>
                            <td class="py-2 text-end">{{ $fmt($c->total_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-4 text-center text-gray-400">{{ __('لا عقود') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الفواتير') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($invoices as $i)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.invoices.show', $i) }}">{{ $i->invoice_number }}</a></td>
                            <td class="py-2"><span class="{{ $badge($i->status) }}">{{ $i->status }}</span></td>
                            <td class="py-2 text-end">{{ $fmt($i->net_amount ?? $i->amount) }}</td>
                            <td class="py-2 text-end text-gray-500">{{ $fmt($i->remaining_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ __('لا فواتير') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('عروض الأسعار') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($quotes as $q)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.quotes.show', $q) }}">{{ $q->quote_number }}</a> — {{ $q->title }}</td>
                            <td class="py-2"><span class="{{ $badge((string) $q->status?->value ?? $q->status) }}">{{ $q->status?->value ?? $q->status }}</span></td>
                            <td class="py-2 text-end">{{ $fmt($q->total_with_tax) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-4 text-center text-gray-400">{{ __('لا عروض') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('أوامر العمل') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($workOrders as $o)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.workorders.show', $o) }}">{{ $o->number }}</a> — {{ $o->title }}</td>
                            <td class="py-2"><span class="{{ $badge($o->status) }}">{{ $o->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="py-4 text-center text-gray-400">{{ __('لا أوامر') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('إذونات التسليم') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($deliveries as $d)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.deliveries.show', $d) }}">{{ $d->number }}</a></td>
                            <td class="py-2"><span class="{{ $badge($d->status) }}">{{ $d->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="py-4 text-center text-gray-400">{{ __('لا إذونات') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('أوامر التركيب') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($installations as $o)
                        <tr>
                            <td class="py-2"><a class="text-indigo-600 hover:underline" href="{{ route('facility.installations.show', $o) }}">{{ $o->number }}</a> — {{ $o->title }}</td>
                            <td class="py-2"><span class="{{ $badge($o->status) }}">{{ $o->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="py-4 text-center text-gray-400">{{ __('لا أوامر تركيب') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

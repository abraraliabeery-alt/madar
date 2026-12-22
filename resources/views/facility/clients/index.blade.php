@extends('facility.layouts.app')

@section('title', __('العملاء'))

@section('content')
<div class="p-6 max-w-6xl">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">{{ __('العملاء') }}</h1>
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'clients.manage'))
            <a href="{{ route('facility.clients.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ عميل جديد') }}</a>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="GET" class="mb-4 flex gap-2">
        <input name="search" value="{{ request('search') }}" placeholder="{{ __('بحث بالاسم أو الجوال أو البريد') }}" class="w-80 px-3 py-2 border border-gray-300 rounded-lg text-sm">
        <button class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('بحث') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('العميل') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('الجوال') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('البريد') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('عروض') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('عقود') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('فواتير') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('أوامر عمل') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('حساب المنصة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($clients as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a class="text-indigo-600 font-semibold hover:underline" href="{{ route('facility.clients.show', $c) }}">{{ $c->name }}</a></td>
                        <td class="px-4 py-3"><bdi dir="ltr">{{ $c->phone ?: '—' }}</bdi></td>
                        <td class="px-4 py-3"><bdi dir="ltr">{{ $c->email ?: '—' }}</bdi></td>
                        <td class="px-4 py-3 text-center">{{ $c->quotes_count }}</td>
                        <td class="px-4 py-3 text-center">{{ $c->contracts_count }}</td>
                        <td class="px-4 py-3 text-center">{{ $c->invoices_count }}</td>
                        <td class="px-4 py-3 text-center">{{ $c->work_orders_count }}</td>
                        <td class="px-4 py-3">{{ $c->user?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">{{ __('لا عملاء بعد — يتسجل العميل تلقائيا أول ما يذكر اسمه في عرض أو عقد، أو أضفه يدويا') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $clients->links() }}</div>
</div>
@endsection

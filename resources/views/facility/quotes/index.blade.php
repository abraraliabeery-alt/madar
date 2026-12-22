@extends('facility.layouts.app')

@section('title', __('عروض الأسعار'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="w-full max-w-6xl mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-gray-800">{{ __('عروض الأسعار') }}</h1>
            <a href="{{ route('facility.quotes.create') }}" class="inline-flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-medium py-2.5 px-4 rounded-md">
                {{ __('+ إنشاء عرض سعر') }}
            </a>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
            <a href="{{ route('facility.quotes.index') }}" class="bg-white rounded-md border p-3 {{ request('status') ? 'border-gray-200' : 'border-teal-500 ring-1 ring-teal-500' }}">
                <div class="text-xs text-gray-500">{{ __('الكل') }}</div>
                <div class="font-bold text-gray-800">{{ $pipeline->sum('count') }}</div>
                <div class="text-xs text-gray-500">{{ number_format($pipeline->sum('total')) }} {{ __('ر.س') }}</div>
            </a>
            @foreach(\App\Enums\QuoteStatus::cases() as $st)
                @php $p = $pipeline[$st->value] ?? ['count' => 0, 'total' => 0]; @endphp
                <a href="{{ route('facility.quotes.index', ['status' => $st->value]) }}" class="bg-white rounded-md border p-3 {{ request('status') === $st->value ? 'border-teal-500 ring-1 ring-teal-500' : 'border-gray-200' }}">
                    <div class="text-xs tone-muted">{{ $st->label() }}</div>
                    <div class="font-bold text-gray-800">{{ $p['count'] }}</div>
                    <div class="text-xs text-gray-500">{{ number_format($p['total']) }} {{ __('ر.س') }}</div>
                </a>
            @endforeach
        </div>

        @if($cfFields->isNotEmpty())
            <form method="GET" class="bg-white rounded-md border border-gray-200 p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                <x-custom-fields-filters :fields="$cfFields" />
                <div><button type="submit" class="w-full py-2 px-4 bg-teal-600 hover:bg-teal-700 text-white rounded-md text-sm">{{ __('بحث') }}</button></div>
            </form>
        @endif

        <div class="bg-white rounded-md border border-gray-200 overflow-hidden">
            <table class="w-full text-sm text-right">
                <thead class="bg-gray-50 text-gray-700">
                    <tr>
                        <th class="px-4 py-3">{{ __('الرقم') }}</th>
                        <th class="px-4 py-3">{{ __('العميل') }}</th>
                        <th class="px-4 py-3">{{ __('البنود') }}</th>
                        <th class="px-4 py-3">{{ __('الإجمالي') }}</th>
                        @foreach($cfColumns as $col)<th class="px-4 py-3">{{ $col->getTranslatedName() }}</th>@endforeach
                        <th class="px-4 py-3">{{ __('الحالة') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotes as $quote)
                        <tr class="border-t border-gray-100">
                            <td class="px-4 py-3">
                                <div class="font-medium whitespace-nowrap">{{ $quote->quote_number }}</div>
                                @if($quote->title)<div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($quote->title, 40) }}</div>@endif
                            </td>
                            <td class="px-4 py-3">{{ $quote->client_name ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $quote->items_count }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ number_format($quote->total, 2) }} {{ __('ر.س') }}</td>
                            @foreach($cfColumns as $col)<td class="px-4 py-3">{{ ($cfValues->get($quote->id)?->get($col->id)?->display()) ?: '—' }}</td>@endforeach
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-{{ $quote->status->color() }}-100 text-{{ $quote->status->color() }}-800">
                                    {{ $quote->status->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('facility.quotes.show', $quote) }}" class="text-teal-600 hover:text-teal-800">{{ __('عرض') }}</a>
                                @if($quote->status === \App\Enums\QuoteStatus::Sent)
                                    <form method="POST" action="{{ route('facility.quotes.convert', $quote) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('سيتم اعتماد عرض السعر كمقبول وإنشاء مشروع له. متابعة؟')) }})">
                                        @csrf
                                        <button class="tone-text font-semibold mr-2">{{ __('انقبل؟ حوله لمشروع') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="px-4 py-8 text-center text-gray-500" colspan="{{ 6 + $cfColumns->count() }}">{{ __('لا يوجد عروض أسعار حاليا') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $quotes->links() }}
    </div>
</div>
@endsection

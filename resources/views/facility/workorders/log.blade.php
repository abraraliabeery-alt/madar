@extends('facility.layouts.app')

@section('title', __('سجل الإنتاج اليومي'))

@php $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0'; @endphp

@section('content')
<div class="p-6">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('سجل الإنتاج اليومي') }}</h1>

    <form method="GET" class="flex flex-wrap gap-3 items-end mb-6">
        <div>
            <label class="block text-xs text-gray-500 mb-1">{{ __('اليوم') }}</label>
            <input type="date" name="date" value="{{ $date }}" class="px-3 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">{{ __('الفني') }}</label>
            <select name="technician" class="px-3 py-2 border border-gray-300 rounded-lg">
                <option value="">{{ __('الكل') }}</option>
                @foreach($team as $t)<option value="{{ $t->id }}" @selected((int) request('technician') === $t->id)>{{ $t->name }}</option>@endforeach
            </select>
        </div>
        <button class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('عرض') }}</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-5 lg:col-span-2">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('إنتاج الفنيين هذا اليوم') }}</h2>
            @if($perTechnician->count())
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($perTechnician as $row)
                        <li class="py-2 flex justify-between">
                            <span class="font-semibold">{{ $row['name'] }}</span>
                            <span class="text-gray-500">{{ $fmt($row['total']) }} — {{ $row['ops'] }} {{ __('عملية') }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-gray-400">{{ __('لا إنتاج مسجلا في هذا اليوم') }}</p>
            @endif
        </div>
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('مهام الفنيين المفتوحة') }}</h2>
            @if($openTasks->count())
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($openTasks as $userId => $orders)
                        <li class="py-2">
                            <span class="font-semibold">{{ $orders->first()->assignee?->name ?? '—' }}</span>
                            <ul class="mt-1 space-y-1">
                                @foreach($orders as $wo)
                                    <li class="text-gray-500">
                                        <a class="text-indigo-600 hover:underline" href="{{ route('facility.workorders.show', $wo) }}">{{ $wo->number }}</a>
                                        — {{ $wo->title }}
                                        @if($wo->due_date)<span class="text-xs">({{ __('يستحق') }} {{ $wo->due_date->toDateString() }})</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-gray-400">{{ __('لا أوامر قيد الإنتاج بفنيين حاليا') }}</p>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الوقت') }}</th>
                    <th class="px-4 py-3">{{ __('أمر العمل') }}</th>
                    <th class="px-4 py-3">{{ __('البند') }}</th>
                    <th class="px-4 py-3">{{ __('الفني') }}</th>
                    <th class="px-4 py-3">{{ __('الكمية') }}</th>
                    <th class="px-4 py-3">{{ __('ملاحظة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($entries as $e)
                    <tr>
                        <td class="px-4 py-3 text-gray-500">{{ $e->created_at->format('H:i') }}</td>
                        <td class="px-4 py-3"><a class="text-indigo-600 hover:underline" href="{{ route('facility.workorders.show', $e->work_order_id) }}">{{ $e->workOrder?->number }}</a></td>
                        <td class="px-4 py-3">{{ $e->item?->description }}</td>
                        <td class="px-4 py-3">{{ $e->user?->name }}</td>
                        <td class="px-4 py-3 font-semibold">{{ $fmt($e->quantity) }} {{ $e->item?->unit }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $e->note }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">{{ __('لا قيود في هذا اليوم') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $entries->links() }}
</div>
@endsection

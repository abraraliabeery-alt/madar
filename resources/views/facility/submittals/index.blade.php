@extends('facility.layouts.app')

@section('title', __('اعتماد المواد'))

@section('content')
@php $pt = fn ($p) => $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #') . $p->id) : '—'; @endphp
<div class="field-screen p-4 md:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('اعتماد المواد') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('قدم المواد للاعتماد، تابع المراجعة، وأعد التقديم بإصدار جديد عند طلب التعديل') }}</p>
        </div>
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'submittals.edit'))
        <a href="{{ route('facility.submittals.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ طلب اعتماد جديد') }}</a>
        @endif
    </div>

    <div class="flex flex-wrap gap-2 mb-4 text-sm">
        <a href="{{ route('facility.submittals.index', request()->except('status', 'page')) }}" class="px-3 py-1.5 rounded-full {{ request('status') ? 'bg-gray-100' : 'bg-indigo-600 text-white' }}">{{ __('الكل') }} ({{ $counts->sum() }})</a>
        @foreach(\App\Models\MaterialSubmittal::STATUSES as $k => $label)
        <a href="{{ route('facility.submittals.index', array_merge(request()->except('page'), ['status' => $k])) }}" class="px-3 py-1.5 rounded-full {{ request('status') === $k ? 'bg-indigo-600 text-white' : 'bg-gray-100' }}">{{ __($label) }} ({{ $counts[$k] ?? 0 }})</a>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap gap-2 mb-4">
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <select name="product_id" class="rounded-lg border-gray-300 text-sm">
            <option value="">{{ __('كل المشاريع') }}</option>
            @foreach($projects as $p)
            <option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $pt($p) }}</option>
            @endforeach
        </select>
        <input name="q" value="{{ request('q') }}" placeholder="{{ __('بحث بالرقم أو المادة أو المصنع') }}" class="rounded-lg border-gray-300 text-sm">
        <button class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">{{ __('تصفية') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الرقم') }}</th>
                    <th class="px-4 py-3">{{ __('المادة') }}</th>
                    <th class="px-4 py-3">{{ __('المشروع') }}</th>
                    <th class="px-4 py-3">{{ __('بند جدول الكميات') }}</th>
                    <th class="px-4 py-3">{{ __('الإصدار') }}</th>
                    <th class="px-4 py-3">{{ __('الموعد') }}</th>
                    <th class="px-4 py-3">{{ __('الحالة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($submittals as $s)
                <tr>
                    <td class="px-4 py-3"><a href="{{ route('facility.submittals.show', $s) }}" class="text-indigo-600 hover:underline">{{ $s->number }}</a></td>
                    <td class="px-4 py-3">{{ $s->title }}@if($s->manufacturer)<div class="text-xs text-gray-500">{{ $s->manufacturer }}</div>@endif</td>
                    <td class="px-4 py-3">{{ $pt($s->project) }}</td>
                    <td class="px-4 py-3">{{ $s->boqItem ? trim(($s->boqItem->code ? $s->boqItem->code . ' — ' : '') . \Illuminate\Support\Str::limit((string) $s->boqItem->tr('description'), 40)) : '—' }}</td>
                    <td class="px-4 py-3">Rev {{ $s->current_revision }}</td>
                    <td class="px-4 py-3 {{ $s->is_overdue ? 'text-red-600 font-semibold' : '' }}">{{ $s->due_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">{{ __('لا توجد طلبات اعتماد بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $submittals->links() }}</div>
</div>
@endsection

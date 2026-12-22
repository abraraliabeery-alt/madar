@extends('facility.layouts.app')

@section('title', __('قيود اليومية'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $statuses = \App\Models\JournalEntry::statusLabels();
    $sources = \App\Models\JournalEntry::sourceLabels();
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('قيود اليومية') }}</h1>
            <p class="text-sm">{{ __('كل قيد برقم تسلسلي لكل سنة ما ينقص، ولا يرحل إلا إذا تساوى المدين والدائن.') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('facility.accounting.journals.integrity') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-scale-balanced me-1"></i>{{ __('سلامة القيود') }}</a>
            <a href="{{ route('facility.accounting.journals.create') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>{{ __('قيد يدوي جديد') }}</a>
        </div>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
        <div class="col-span-2"><label>{{ __('بحث') }}</label><input name="q" value="{{ request('q') }}" class="w-full" placeholder="{{ __('رقم القيد أو البيان') }}"></div>
        <div><label>{{ __('الحالة') }}</label><select name="status" class="w-full"><option value="">{{ __('الكل') }}</option>@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label>{{ __('من') }}</label><input type="date" name="from" value="{{ request('from') }}" class="w-full"></div>
        <div><label>{{ __('إلى') }}</label><input type="date" name="to" value="{{ request('to') }}" class="w-full"></div>
        <div><button class="btn btn-outline-secondary w-full"><i class="fas fa-filter me-1"></i>{{ __('تصفية') }}</button></div>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('رقم القيد') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('البيان') }}</th><th>{{ __('النوع') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse($journals as $j)
                <tr class="{{ $j->status === 'reversed' ? 'opacity-60' : '' }}">
                    <td class="whitespace-nowrap font-semibold"><a href="{{ route('facility.accounting.journals.show', $j) }}">{{ $j->number ?: __('مسودة') . ' #' . $j->id }}</a></td>
                    <td class="whitespace-nowrap">{{ $j->entry_date?->format('Y-m-d') }}</td>
                    <td class="text-xs">{{ \Illuminate\Support\Str::limit(\App\Support\GeneratedText::show($j->description), 90) }}</td>
                    <td class="text-xs">{{ $sources[$j->source] ?? $j->source }}</td>
                    <td class="whitespace-nowrap">{{ $fmt($j->total_debit) }}</td>
                    <td class="whitespace-nowrap">{{ $fmt($j->total_credit) }}</td>
                    <td><span class="px-2 py-0.5 rounded-full text-xs {{ $j->isBalanced() ? 'tone-soft' : 'tone-outline' }}">{{ $statuses[$j->status] ?? $j->status }}@unless($j->isBalanced()) — {{ __('غير متوازن') }}@endunless</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center tone-muted py-6">{{ __('لا توجد قيود بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $journals->links() }}</div>
</div>
@endsection

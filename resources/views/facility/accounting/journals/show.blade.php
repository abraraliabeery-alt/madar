@extends('facility.layouts.app')

@section('title', __('قيد يومية') . ' ' . ($journal->number ?: '#' . $journal->id))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $statuses = \App\Models\JournalEntry::statusLabels();
    $sources = \App\Models\JournalEntry::sourceLabels();
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('قيد يومية') }} {{ $journal->number ?: __('مسودة') . ' #' . $journal->id }}</h1>
            <p class="text-sm">{{ \App\Support\GeneratedText::show($journal->description) }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('facility.accounting.journals.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('كل القيود') }}</a>
            @if($journal->status === 'draft')
                <a href="{{ route('facility.accounting.journals.edit', $journal) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-pen me-1"></i>{{ __('تعديل') }}</a>
                <form method="POST" action="{{ route('facility.accounting.journals.post', $journal) }}">@csrf<button class="btn btn-primary btn-sm"><i class="fas fa-check me-1"></i>{{ __('ترحيل') }}</button></form>
                <form method="POST" action="{{ route('facility.accounting.journals.destroy', $journal) }}" onsubmit="return confirm('{{ __('حذف المسودة؟') }}')">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm"><i class="fas fa-trash"></i></button></form>
            @elseif($journal->status === 'posted')
                <form method="POST" action="{{ route('facility.accounting.journals.reverse', $journal) }}" class="flex gap-2" onsubmit="return confirm('{{ __('عكس القيد بقيد معاكس؟') }}')">
                    @csrf
                    <input name="reason" placeholder="{{ __('سبب العكس') }}">
                    <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-rotate-left me-1"></i>{{ __('عكس القيد') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-5 grid grid-cols-2 md:grid-cols-5 gap-4 text-sm">
        <div><div class="tone-muted">{{ __('التاريخ') }}</div><div class="font-semibold">{{ $journal->entry_date?->format('Y-m-d') }}</div></div>
        <div><div class="tone-muted">{{ __('النوع') }}</div><div class="font-semibold">{{ $sources[$journal->source] ?? $journal->source }}</div></div>
        <div><div class="tone-muted">{{ __('الحالة') }}</div><div class="font-semibold">{{ $statuses[$journal->status] ?? $journal->status }}</div></div>
        <div><div class="tone-muted">{{ __('المرجع') }}</div><div class="font-semibold">{{ \App\Models\JournalEntry::referenceLabel($journal->reference_type) ?: '—' }} {{ $journal->reference_id ? '#' . $journal->reference_id : '' }}</div></div>
        <div><div class="tone-muted">{{ __('أنشأه') }}</div><div class="font-semibold">{{ $journal->createdBy?->name ?? '—' }}</div></div>
        @if($journal->reversalOf)<div class="col-span-2">{{ __('يعكس القيد') }} <a href="{{ route('facility.accounting.journals.show', $journal->reversalOf) }}">{{ $journal->reversalOf->number }}</a></div>@endif
        @if($journal->reversedBy)<div class="col-span-2">{{ __('عكس بالقيد') }} <a href="{{ route('facility.accounting.journals.show', $journal->reversedBy) }}">{{ $journal->reversedBy->number }}</a></div>@endif
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('البيان') }}</th><th>{{ __('مركز التكلفة') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th></tr></thead>
            <tbody>
            @if($journal->status === 'draft')
                @foreach($journal->draft_lines ?? [] as $l)
                    @php $a = $draftAccounts->get($l['account_id']); @endphp
                    <tr><td>{{ $a ? $a->account_code . ' — ' . ($a->account_name ?: $a->account_name_ar) : '—' }}</td><td class="text-xs">{{ $l['description'] ?? '' }}</td><td></td><td>{{ $l['debit'] > 0 ? $fmt($l['debit']) : '' }}</td><td>{{ $l['credit'] > 0 ? $fmt($l['credit']) : '' }}</td></tr>
                @endforeach
            @else
                @foreach($journal->lines as $l)
                    <tr>
                        <td>{{ $l->account ? $l->account->account_code . ' — ' . ($l->account->account_name ?: $l->account->account_name_ar) : '—' }}</td>
                        <td class="text-xs">{{ \App\Support\GeneratedText::show($l->description) }}</td>
                        <td class="text-xs">{{ $l->costCenter?->label }}</td>
                        <td>{{ $l->entry_type === 'debit' ? $fmt($l->amount) : '' }}</td>
                        <td>{{ $l->entry_type === 'credit' ? $fmt($l->amount) : '' }}</td>
                    </tr>
                @endforeach
            @endif
            </tbody>
            <tfoot><tr class="font-bold"><td colspan="3">{{ __('الإجمالي') }}</td><td>{{ $fmt($journal->total_debit) }}</td><td>{{ $fmt($journal->total_credit) }}</td></tr></tfoot>
        </table>
    </div>
</div>
@endsection

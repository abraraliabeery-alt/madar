@extends('facility.layouts.app')

@section('title', __('التسوية البنكية') . ' — ' . $rec->statement_date->format('Y-m-d'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $draft = $rec->status === 'draft';
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <a href="{{ route('facility.accounting.reconciliations.index') }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ __('التسوية البنكية') }}</a>
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $rec->account->account_code }} — {{ $rec->account->account_name }}</h1>
            <p class="text-sm">{{ __('كشف بتاريخ') }} {{ $rec->statement_date->format('Y-m-d') }} · {{ $draft ? __('مسودة') : __('مكتملة') . ' ' . $rec->completed_at?->format('Y-m-d') }}</p>
        </div>
        @if($draft)
            <form method="POST" action="{{ route('facility.accounting.reconciliations.destroy', $rec) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف مسودة التسوية؟')) }})">
                @csrf @method('DELETE')
                <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-trash me-1"></i>{{ __('حذف المسودة') }}</button>
            </form>
        @endif
    </div>

    {{-- Live balance strip --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6" id="recStrip"
         data-base="{{ $reconciledBase }}" data-statement="{{ (float) $rec->statement_balance }}">
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('رصيد كشف البنك') }}</p><p class="text-xl font-bold">{{ $fmt($rec->statement_balance) }}</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('الرصيد الدفتري بتاريخ الكشف') }}</p><p class="text-xl font-bold">{{ $fmt($rec->book_balance) }}</p></div>
        <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ __('رصيد الحركات المحددة') }}</p><p class="text-xl font-bold" id="recCleared">{{ $fmt($rec->cleared_balance) }}</p></div>
        <div class="p-4 rounded-2xl border" id="recDiffBox" style="border-color:var(--brand-brown)"><p class="text-xs tone-muted">{{ __('الفرق') }}</p><p class="text-xl font-bold tone-text" id="recDiff">{{ $fmt($rec->difference) }}</p><p class="text-[11px] tone-muted" id="recDiffHint">{{ __('يجب أن يكون صفرا للمتابعة') }}</p></div>
    </div>

    @if($draft)
        <details class="bg-white rounded-lg shadow-sm p-5 mb-6">
            <summary class="text-sm font-semibold cursor-pointer"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('حركة في الكشف وليست في الدفاتر؟ (رسوم أو فوائد بنكية)') }}</summary>
            <form method="POST" action="{{ route('facility.accounting.reconciliations.adjust', $rec) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end mt-4">
                @csrf
                <div><label>{{ __('النوع') }}</label><select name="type" class="w-full"><option value="charges">{{ __('رسوم بنكية (مصروف)') }}</option><option value="interest">{{ __('فوائد / عوائد بنكية (إيراد)') }}</option></select></div>
                <div><label>{{ __('المبلغ') }}</label><input type="number" step="0.01" min="0.01" name="amount" required class="w-full"></div>
                <div><label>{{ __('البيان') }}</label><input name="description" class="w-full"></div>
                <div><button class="btn btn-outline-secondary w-full">{{ __('تسجيل القيد') }}</button></div>
            </form>
        </details>
    @endif

    <form method="POST" action="{{ route('facility.accounting.reconciliations.complete', $rec) }}">
        @csrf
        <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
            <h2 class="text-sm font-semibold"><i class="fas fa-list-check ml-1 tone-text"></i>{{ $draft ? __('حدد الحركات الظاهرة في كشف البنك') : __('الحركات المطابقة') }}</h2>
            @if($draft && $entries->isNotEmpty())
                <label class="text-xs inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" id="recAll"> {{ __('تحديد الكل') }}</label>
            @endif
        </div>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-4">
            <table class="w-full text-sm">
                <thead><tr>@if($draft)<th style="width:2.5rem"></th>@endif<th>{{ __('التاريخ') }}</th><th>{{ __('البيان') }}</th><th>{{ __('إيداع') }}</th><th>{{ __('سحب') }}</th></tr></thead>
                <tbody>
                    @forelse($entries as $e)
                        <tr>
                            @if($draft)<td><input type="checkbox" name="entry_ids[]" value="{{ $e->id }}" data-amount="{{ $e->signed_amount }}" class="rec-tick"></td>@endif
                            <td class="whitespace-nowrap">{{ $e->entry_date->format('Y-m-d') }}</td>
                            <td>{{ \App\Support\GeneratedText::show($e->description) }}</td>
                            <td class="tone-text font-semibold">{{ $e->signed_amount > 0 ? $fmt($e->signed_amount) : '' }}</td>
                            <td>{{ $e->signed_amount < 0 ? $fmt(-$e->signed_amount) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center tone-muted py-6">{{ __('لا توجد حركات غير مطابقة حتى تاريخ الكشف.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($draft)
            <button class="btn btn-primary" id="recDone"><i class="fas fa-check-double me-1"></i>{{ __('إتمام التسوية') }}</button>
        @endif
    </form>
</div>

@if($draft)
<script>
(function () {
    var strip = document.getElementById('recStrip');
    var base = parseFloat(strip.dataset.base), statement = parseFloat(strip.dataset.statement);
    var ticks = document.querySelectorAll('.rec-tick'), all = document.getElementById('recAll');
    var fmt = function (v) { return v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    function update() {
        var cleared = base;
        ticks.forEach(function (t) { if (t.checked) cleared += parseFloat(t.dataset.amount); });
        var diff = Math.round((statement - cleared) * 100) / 100;
        document.getElementById('recCleared').textContent = fmt(cleared);
        document.getElementById('recDiff').textContent = fmt(diff);
        var ok = Math.abs(diff) < 0.01;
        document.getElementById('recDiffBox').style.borderColor = ok ? 'var(--brand-border)' : 'var(--brand-brown)';
        document.getElementById('recDiffHint').textContent = ok ? {{ \Illuminate\Support\Js::from(__('متطابق — يمكنك المتابعة')) }} : {{ \Illuminate\Support\Js::from(__('يجب أن يكون صفرا للمتابعة')) }};
        document.getElementById('recDone').disabled = !ok;
    }
    ticks.forEach(function (t) { t.addEventListener('change', update); });
    if (all) all.addEventListener('change', function () { ticks.forEach(function (t) { t.checked = all.checked; }); update(); });
    update();
})();
</script>
@endif
@endsection

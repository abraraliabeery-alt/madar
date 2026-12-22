@extends('facility.layouts.app')

@section('title', $journal ? __('تعديل مسودة قيد') : __('قيد يدوي جديد'))

@php
    $accName = fn ($a) => $a->account_code . ' — ' . ($a->account_name ?: $a->account_name_ar);
    $lines = old('lines', $journal?->draft_lines ?? [[], []]);
    while (count($lines) < 2) { $lines[] = []; }
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ $journal ? __('تعديل مسودة قيد') : __('قيد يدوي جديد') }}</h1>
        <p class="text-sm">{{ __('أضف أي عدد من الأسطر. كل سطر مدين أو دائن على حساب، ويمكن تحميله على مركز تكلفة. الترحيل يرفض إذا لم يتساو المدين والدائن.') }}</p>
    </div>

    <form method="POST" action="{{ $journal ? route('facility.accounting.journals.update', $journal) : route('facility.accounting.journals.store') }}" class="bg-white rounded-lg shadow-sm p-5" data-autosave="journal-{{ $journal?->id ?? 'new' }}">
        @csrf
        @if($journal) @method('PUT') @endif
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-5">
            <div><label>{{ __('تاريخ القيد') }}</label><input type="date" name="entry_date" value="{{ old('entry_date', $journal?->entry_date?->toDateString() ?? now()->toDateString()) }}" required class="w-full"></div>
            <div class="md:col-span-2"><label>{{ __('البيان') }}</label><input name="description" value="{{ old('description', $journal?->description) }}" required class="w-full"></div>
            <div>
                <label>{{ __('مركز التكلفة (للقيد كله)') }}</label>
                <select name="cost_center_id" class="w-full"><option value="">—</option>@foreach($costCenters as $cc)<option value="{{ $cc->id }}" @selected(old('cost_center_id', $journal?->cost_center_id) == $cc->id)>{{ $cc->label }}</option>@endforeach</select>
            </div>
        </div>

        <div class="overflow-x-auto">
        <table class="w-full text-sm" id="jvLines" data-grid="lines">
            <thead><tr><th style="min-width:260px">{{ __('الحساب') }}</th><th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th><th>{{ __('مركز التكلفة') }}</th><th>{{ __('بيان السطر') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($lines as $i => $l)
                <tr class="jv-line">
                    <td><select name="lines[{{ $i }}][account_id]" class="w-full"><option value="">—</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(($l['account_id'] ?? null) == $a->id)>{{ $accName($a) }}</option>@endforeach</select></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" value="{{ ($l['debit'] ?? 0) > 0 ? $l['debit'] : '' }}" class="w-full jv-debit"></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" value="{{ ($l['credit'] ?? 0) > 0 ? $l['credit'] : '' }}" class="w-full jv-credit"></td>
                    <td><select name="lines[{{ $i }}][cost_center_id]" class="w-full"><option value="">—</option>@foreach($costCenters as $cc)<option value="{{ $cc->id }}" @selected(($l['cost_center_id'] ?? null) == $cc->id)>{{ $cc->label }}</option>@endforeach</select></td>
                    <td><input name="lines[{{ $i }}][description]" value="{{ $l['description'] ?? '' }}" class="w-full"></td>
                    <td><button type="button" class="jv-remove tone-text" title="{{ __('حذف السطر') }}"><i class="fas fa-trash"></i></button></td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
                <tr class="font-bold"><td>{{ __('الإجمالي') }}</td><td id="jvDebit">0.00</td><td id="jvCredit">0.00</td><td colspan="3" id="jvDiff"></td></tr>
            </tfoot>
        </table>
        </div>
        <button type="button" id="jvAdd" class="btn btn-outline-secondary btn-sm mt-3"><i class="fas fa-plus me-1"></i>{{ __('إضافة سطر') }}</button>
        <p class="text-xs tone-muted mt-2"><i class="fas fa-keyboard me-1"></i>{{ __('Enter ينزل للسطر التالي (ويضيف سطرا في الآخر) · اكتب = في خانة المدين أو الدائن ليكمل الفرق تلقائيا · الصق أسطرا من Excel: الحساب، مدين، دائن، مركز التكلفة، البيان') }}</p>

        <div class="flex gap-2 justify-end mt-6">
            <button name="action" value="draft" class="btn btn-outline-secondary"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ كمسودة') }}</button>
            <button name="action" value="post" id="jvPost" class="btn btn-primary"><i class="fas fa-check me-1"></i>{{ __('ترحيل القيد') }}</button>
        </div>
    </form>
</div>

<script>
(function () {
    var body = document.querySelector('#jvLines tbody');
    var labels = {balanced: {{ \Illuminate\Support\Js::from(__('متوازن')) }}, diff: {{ \Illuminate\Support\Js::from(__('الفرق')) }}};
    function total() {
        var d = 0, c = 0;
        body.querySelectorAll('.jv-debit').forEach(function (i) { d += parseFloat(i.value || 0); });
        body.querySelectorAll('.jv-credit').forEach(function (i) { c += parseFloat(i.value || 0); });
        document.getElementById('jvDebit').textContent = d.toFixed(2);
        document.getElementById('jvCredit').textContent = c.toFixed(2);
        var ok = Math.abs(d - c) < 0.005 && d > 0;
        document.getElementById('jvDiff').textContent = ok ? labels.balanced : labels.diff + ': ' + (d - c).toFixed(2);
        document.getElementById('jvPost').disabled = !ok;
    }
    function renumber() {
        body.querySelectorAll('tr.jv-line').forEach(function (tr, i) {
            tr.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); });
        });
    }
    document.getElementById('jvAdd').addEventListener('click', function () {
        var tr = body.querySelector('tr.jv-line').cloneNode(true);
        tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        tr.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
        body.appendChild(tr); renumber(); total();
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest('.jv-remove');
        if (b && body.querySelectorAll('tr.jv-line').length > 2) { b.closest('tr').remove(); renumber(); total(); }
    });
    // '=' in an amount cell puts the difference that balances the entry
    body.addEventListener('keydown', function (e) {
        if (e.key !== '=' || !(e.target.classList.contains('jv-debit') || e.target.classList.contains('jv-credit'))) return;
        e.preventDefault();
        e.target.value = '';
        var d = 0, c = 0;
        body.querySelectorAll('.jv-debit').forEach(function (i) { d += parseFloat(i.value || 0); });
        body.querySelectorAll('.jv-credit').forEach(function (i) { c += parseFloat(i.value || 0); });
        var need = e.target.classList.contains('jv-debit') ? c - d : d - c;
        if (need > 0) { e.target.value = need.toFixed(2); e.target.dispatchEvent(new Event('input', {bubbles: true})); }
    });
    body.addEventListener('input', function (e) {
        var tr = e.target.closest('tr');
        if (e.target.classList.contains('jv-debit') && e.target.value) tr.querySelector('.jv-credit').value = '';
        if (e.target.classList.contains('jv-credit') && e.target.value) tr.querySelector('.jv-debit').value = '';
        total();
    });
    total();
})();
</script>
@endsection

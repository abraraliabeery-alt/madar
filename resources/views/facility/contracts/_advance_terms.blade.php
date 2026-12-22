{{-- الدفعة المقدمة لعقد التنفيذ: نسبة من قيمة العقد بسقف اختياري، وتسترد تدريجيا من المستخلصات --}}
@php $c = $contract ?? null; @endphp
<div class="mb-4 rounded-lg border p-4" style="border-color:var(--brand-border)">
    <p class="text-sm font-semibold mb-1"><i class="fas fa-hand-holding-dollar ml-1 tone-text"></i>{{ __('الدفعة المقدمة') }}</p>
    <p class="text-xs text-gray-500 mb-3">{{ __('تصرف للمقاول عند بداية العقد مقابل ضمان بنكي بنفس قيمتها، وتخصم تدريجيا من كل مستخلص حتى تسترد كاملة. تسجل كالتزام لا كإيراد.') }}</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label for="advance_rate" class="block text-sm font-medium text-gray-700 mb-1">{{ __('نسبة الدفعة المقدمة %') }}</label>
            <input type="number" name="advance_rate" id="advance_rate" step="0.01" min="0" max="100" placeholder="{{ __('مثال: 10') }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2" value="{{ old('advance_rate', $c?->advance_rate !== null ? (float) $c->advance_rate : null) }}">
            @error('advance_rate')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="advance_cap" class="block text-sm font-medium text-gray-700 mb-1">{{ __('سقف الدفعة (ر.س) — اختياري') }}</label>
            <input type="number" name="advance_cap" id="advance_cap" step="0.01" min="0"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2" value="{{ old('advance_cap', $c?->advance_cap !== null ? (float) $c->advance_cap : null) }}">
            @error('advance_cap')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="advance_recovery_rate" class="block text-sm font-medium text-gray-700 mb-1">{{ __('نسبة الاسترداد من كل مستخلص %') }}</label>
            <input type="number" name="advance_recovery_rate" id="advance_recovery_rate" step="0.01" min="0" max="100" placeholder="{{ __('نفس نسبة الدفعة') }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2" value="{{ old('advance_recovery_rate', $c?->advance_recovery_rate !== null ? (float) $c->advance_recovery_rate : null) }}">
            @error('advance_recovery_rate')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="text-xs text-gray-500 mt-2" id="advance_preview" data-no-unify></p>
</div>
<script>
(function () {
    const t = document.getElementById('total_amount'), r = document.getElementById('advance_rate'), cap = document.getElementById('advance_cap'), out = document.getElementById('advance_preview');
    if (!t || !r || !out) return;
    const label = @json(__('قيمة الدفعة المقدمة')), vat = @json(__('+ ضريبة 15% عند الإصدار'));
    const calc = () => {
        const total = parseFloat(t.value) || 0, rate = parseFloat(r.value) || 0, c = parseFloat(cap.value) || 0;
        let a = Math.round(total * rate) / 100;
        if (c > 0) a = Math.min(a, c);
        out.textContent = a > 0 ? label + ': ' + a.toLocaleString(undefined, {maximumFractionDigits: 2}) + ' ' + vat : '';
    };
    [t, r, cap].forEach(el => el && el.addEventListener('input', calc));
    calc();
})();
</script>

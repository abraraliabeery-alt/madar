{{-- "Verify at Wathq" for a CR input. Params: $facilityId, $cr (current value), $fill = [result key => input name] --}}
@php
    $wathqOn = \App\Support\Wathq\WathqLookup::available($facilityId);
    $v = $cr ? (\App\Support\Wathq\WathqLookup::verified($facilityId)[$cr] ?? null) : null;
    $fill = $fill ?? ['name' => 'name', 'address' => 'address'];
@endphp
<div class="mt-1 flex items-center gap-2 text-xs" x-data="{ busy: false, msg: '', ok: {{ $v ? 'true' : 'false' }} }">
    @if($wathqOn)
    <button type="button" class="px-2 py-1 rounded border border-emerald-300 text-emerald-700 hover:bg-emerald-50 disabled:opacity-50" :disabled="busy"
        @click="
            const form = $el.closest('form'); const input = form.querySelector('[name=cr_number]');
            busy = true; msg = '';
            fetch('{{ route('facility.wathq.lookup') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ cr: input.value }) })
              .then(r => r.json()).then(j => {
                busy = false; ok = j.ok;
                if (!j.ok) { msg = j.message; return; }
                const d = j.data; const map = @js($fill);
                const val = { name: d.name, address: d.address ? d.address.line : null, cr_number: d.cr_number };
                for (const [k, field] of Object.entries(map)) { const el = form.querySelector('[name=' + field + ']'); if (el && val[k] && !el.value) el.value = val[k]; }
                msg = (d.name || '') + (d.status ? ' — ' + d.status : '') + (d.expiry_date ? ' — {{ __('ينتهي') }} ' + d.expiry_date : '');
              }).catch(() => { busy = false; ok = false; msg = '{{ __('تعذر الاتصال') }}'; });
        ">
        <i class="fas fa-circle-check"></i> {{ __('تحقق من واثق') }}
    </button>
    @endif
    <span x-show="ok" class="inline-flex items-center gap-1 text-emerald-700" title="{{ $v ? __('تم التحقق') . ' ' . \Illuminate\Support\Carbon::parse($v->verified_at)->format('Y-m-d') : '' }}"><i class="fas fa-shield-halved"></i> {{ __('موثق من واثق') }}</span>
    <span x-text="msg" :class="ok ? 'text-gray-600' : 'text-red-600'"></span>
</div>

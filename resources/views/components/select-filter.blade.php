{{--
    A search box that narrows the options of a long <select> as the user types (shown only past $min options).
    Usage: @include('components.select-filter', ['for' => 'product_id'])
--}}
@php $min = $min ?? 12; @endphp
<input type="search" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 mb-2 text-sm form-control" data-select-filter="{{ $for }}"
       placeholder="{{ $placeholder ?? __('ابحث في القائمة...') }}" autocomplete="off" hidden>
@once
@push('scripts')
<script>
document.querySelectorAll('[data-select-filter]').forEach(function (box) {
    var sel = document.getElementById(box.dataset.selectFilter);
    if (!sel || sel.options.length <= {{ (int) $min }}) return;
    box.hidden = false;
    box.addEventListener('input', function () {
        var q = box.value.trim().toLowerCase();
        Array.prototype.forEach.call(sel.options, function (o) {
            o.hidden = q !== '' && o.value !== '' && !o.selected && o.text.toLowerCase().indexOf(q) === -1;
        });
    });
});
</script>
@endpush
@endonce

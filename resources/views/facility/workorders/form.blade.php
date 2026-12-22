@extends('facility.layouts.app')

@section('title', $order->exists ? __('تعديل أمر العمل') : __('أمر عمل جديد'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $projectName = fn ($p) => ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id);
    $rows = old('items', $lines);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ $order->exists ? __('تعديل أمر العمل') . ' ' . $order->number : __('أمر عمل جديد') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $order->exists ? route('facility.workorders.update', $order) : route('facility.workorders.store') }}">
        @csrf
        @if($order->exists) @method('PUT') @endif

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [
                        ['key' => 'title', 'label' => __('عنوان أمر العمل'), 'requiredFirst' => true],
                        ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3],
                    ],
                    'items' => $order->exists ? $order->translations->map(fn ($t) => ['locale' => $t->locale, 'title' => $t->title, 'description' => $t->description])->values()->all() : [],
                ])
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العميل') }}</label>
                <select name="client_id" id="clientSelect" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($clients as $c)<option value="{{ $c->id }}" data-phone="{{ $c->phone }}" @selected((int) old('client_id', $order->client_id) === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                @if($clients->isEmpty())<p class="text-xs text-gray-400 mt-1">{{ __('سجل العميل أولا من') }} <a class="text-indigo-600 hover:underline" href="{{ route('facility.clients.create') }}">{{ __('سجل العملاء') }}</a></p>@endif
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('الأولوية') }}</label>
                <select name="priority" class="{{ $cls }}">
                    @foreach(\App\Models\WorkOrder::PRIORITIES as $k => $label)<option value="{{ $k }}" @selected(old('priority', $order->priority) === $k)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العينة المعتمدة (اختياري)') }}</label>
                <select name="sample_order_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($samples as $s)<option value="{{ $s->id }}" @selected((int) old('sample_order_id', $order->sample_order_id) === $s->id)>{{ $s->number }} — {{ $s->title }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المشروع (اختياري)') }}</label>
                @php($currentRef = $order->product_id ? 'p:'.$order->product_id : ($order->re_project_id ? 'r:'.$order->re_project_id : ''))
                <select name="project_ref" id="projectSelect" class="{{ $cls }}">
                    <option value="">{{ __('— اختر العميل أولا —') }}</option>
                    @foreach($projects->groupBy('group') as $group => $list)
                        <optgroup label="{{ $group === 'development' ? __('مشاريع التطوير') : __('مشاريع المقاولات') }}">
                            @foreach($list as $p)<option value="{{ $p['value'] }}" @selected(old('project_ref', $currentRef) === $p['value'])>{{ $p['label'] }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('المسؤول عن التنفيذ') }}</label>
                <select name="assigned_to" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($team as $e)<option value="{{ $e->user_id }}" @selected((int) old('assigned_to', $order->assigned_to) === (int) $e->user_id)>{{ $e->user->name }} — {{ $e->employee_number }}</option>@endforeach
                    @if($order->assigned_to && $team->where('user_id', $order->assigned_to)->isEmpty())
                        <option value="{{ $order->assigned_to }}" selected>{{ $order->assignee?->name ?? $order->assigned_to }}</option>
                    @endif
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ الاستحقاق') }}</label>
                <input type="date" name="due_date" value="{{ old('due_date', $order->due_date?->toDateString()) }}" class="{{ $cls }}">
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-gray-700">{{ __('بنود الإنتاج') }}</h2>
                <button type="button" id="addItem" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ بند') }}</button>
            </div>
            <div id="items" class="space-y-3">
                @foreach($rows as $i => $row)
                    <div class="item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start">
                        <input name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" placeholder="{{ __('الوصف') }}" required maxlength="255" class="col-span-4 {{ $cls }}">
                        <select name="items[{{ $i }}][recipe_id]" class="col-span-2 md:col-span-3 {{ $cls }}">
                            <option value="">{{ __('بدون وصفة') }}</option>
                            @foreach($recipes as $r)<option value="{{ $r->id }}" @selected((int) ($row['recipe_id'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach
                        </select>
                        <input name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" placeholder="{{ __('الوحدة') }}" maxlength="30" class="col-span-1 md:col-span-2 {{ $cls }}">
                        <input type="number" step="0.001" min="0.001" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" placeholder="{{ __('الكمية') }}" required class="col-span-1 md:col-span-2 {{ $cls }}">
                        <button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>
                    </div>
                @endforeach
            </div>
        </div>

        <x-custom-fields entity="work_order" :model="$order" />

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ $order->exists ? route('facility.workorders.show', $order) : route('facility.workorders.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>

<script>
(function () {
    var box = document.getElementById('items');
    var next = box.querySelectorAll('.item-row').length;
    var cls = {{ \Illuminate\Support\Js::from($cls) }};
    var ph = {d: {{ \Illuminate\Support\Js::from(__('الوصف')) }}, u: {{ \Illuminate\Support\Js::from(__('الوحدة')) }}, q: {{ \Illuminate\Support\Js::from(__('الكمية')) }}, r: {{ \Illuminate\Support\Js::from(__('بدون وصفة')) }}};
    var recipeOptions = {{ \Illuminate\Support\Js::from($recipes->map(fn ($r) => '<option value="' . $r->id . '">' . e($r->name) . '</option>')->implode('')) }};
    document.getElementById('addItem').addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'item-row grid grid-cols-4 md:grid-cols-12 gap-3 items-start';
        row.innerHTML = '<input name="items[' + next + '][description]" placeholder="' + ph.d + '" required maxlength="255" class="col-span-4 ' + cls + '">' +
            '<select name="items[' + next + '][recipe_id]" class="col-span-2 md:col-span-3 ' + cls + '"><option value="">' + ph.r + '</option>' + recipeOptions + '</select>' +
            '<input name="items[' + next + '][unit]" placeholder="' + ph.u + '" maxlength="30" class="col-span-1 md:col-span-2 ' + cls + '">' +
            '<input type="number" step="0.001" min="0.001" name="items[' + next + '][quantity]" value="1" placeholder="' + ph.q + '" required class="col-span-1 md:col-span-2 ' + cls + '">' +
            '<button type="button" class="remove-item col-span-1 text-red-500 text-lg">×</button>';
        box.appendChild(row);
        next++;
    });
    box.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-item') && box.querySelectorAll('.item-row').length > 1) {
            e.target.closest('.item-row').remove();
        }
    });

    // client → projects cascade
    var clientSel = document.getElementById('clientSelect');
    var projectSel = document.getElementById('projectSelect');
    var url = {{ \Illuminate\Support\Js::from(route('facility.workorders.client-projects')) }};
    var emptyLabel = {{ \Illuminate\Support\Js::from(__('— اختر العميل أولا —')) }};
    var groups = {contracting: {{ \Illuminate\Support\Js::from(__('مشاريع المقاولات')) }}, development: {{ \Illuminate\Support\Js::from(__('مشاريع التطوير')) }}};
    clientSel.addEventListener('change', function () {
        var keep = projectSel.value;
        fetch(url + '?client=' + encodeURIComponent(clientSel.value), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (list) {
                projectSel.innerHTML = '<option value="">' + emptyLabel + '</option>';
                var byGroup = {};
                list.forEach(function (p) { (byGroup[p.group] = byGroup[p.group] || []).push(p); });
                Object.keys(byGroup).forEach(function (g) {
                    var og = document.createElement('optgroup');
                    og.label = groups[g] || g;
                    byGroup[g].forEach(function (p) {
                        var o = document.createElement('option');
                        o.value = p.value; o.textContent = p.label;
                        if (p.value === keep) o.selected = true;
                        og.appendChild(o);
                    });
                    projectSel.appendChild(og);
                });
            });
    });
})();
</script>
@endsection

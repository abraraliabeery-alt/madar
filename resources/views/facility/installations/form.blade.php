@extends('facility.layouts.app')

@section('title', $order->exists ? __('تعديل أمر التركيب') : __('أمر تركيب جديد'))

@php
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $projectName = fn ($p) => ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id);
@endphp

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ $order->exists ? __('تعديل أمر التركيب') . ' ' . $order->number : __('أمر تركيب جديد') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $order->exists ? route('facility.installations.update', $order) : route('facility.installations.store') }}">
        @csrf
        @if($order->exists) @method('PUT') @endif

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [
                        ['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true],
                        ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3],
                    ],
                    'items' => $order->exists ? $order->translations->map(fn ($t) => ['locale' => $t->locale, 'title' => $t->title, 'description' => $t->description])->values()->all() : [],
                ])
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('أمر العمل (اختياري)') }}</label>
                <select name="work_order_id" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($workOrders as $w)<option value="{{ $w->id }}" @selected((int) old('work_order_id', $order->work_order_id) === $w->id)>{{ $w->number }} — {{ $w->title }}</option>@endforeach
                </select>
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
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('جوال العميل') }}</label>
                <input name="client_phone" id="clientPhone" value="{{ old('client_phone', $order->client_phone) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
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
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('عنوان الموقع') }}</label>
                <input name="site_address" value="{{ old('site_address', $order->site_address) }}" maxlength="1000" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ التركيب') }}</label>
                <input type="date" name="scheduled_date" value="{{ old('scheduled_date', $order->scheduled_date?->toDateString()) }}" class="{{ $cls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('الفني المسؤول') }}</label>
                <select name="assigned_to" class="{{ $cls }}">
                    <option value="">—</option>
                    @foreach($team as $e)<option value="{{ $e->user_id }}" @selected((int) old('assigned_to', $order->assigned_to) === (int) $e->user_id)>{{ $e->user->name }} — {{ $e->employee_number }}</option>@endforeach
                    @if($order->assigned_to && $team->where('user_id', $order->assigned_to)->isEmpty())
                        <option value="{{ $order->assigned_to }}" selected>{{ $order->assignee?->name ?? $order->assigned_to }}</option>
                    @endif
                </select>
            </div>
        </div>

        <x-custom-fields entity="installation_order" :model="$order" />

        <div class="flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ $order->exists ? route('facility.installations.show', $order) : route('facility.installations.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>

<script>
(function () {
    var clientSel = document.getElementById('clientSelect');
    var phoneInp = document.getElementById('clientPhone');
    var projectSel = document.getElementById('projectSelect');
    var url = {{ \Illuminate\Support\Js::from(route('facility.workorders.client-projects')) }};
    var emptyLabel = {{ \Illuminate\Support\Js::from(__('— اختر العميل أولا —')) }};
    var groups = {contracting: {{ \Illuminate\Support\Js::from(__('مشاريع المقاولات')) }}, development: {{ \Illuminate\Support\Js::from(__('مشاريع التطوير')) }}};
    clientSel.addEventListener('change', function () {
        var opt = clientSel.options[clientSel.selectedIndex];
        if (opt && opt.dataset.phone && !phoneInp.value) phoneInp.value = opt.dataset.phone;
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

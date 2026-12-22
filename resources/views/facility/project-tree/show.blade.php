@extends('facility.layouts.app')

@section('title', __('شجرة المشروع') . ' - ' . $root->title)

@php
    $fmtArea = fn ($a) => $a > 0 ? number_format($a, $a == floor($a) ? 0 : 2) . ' ' . __('م²') : '';
    $rootTotals = $tree['totals'][$root->id];
@endphp

@section('content')
<style>
    .pt-tree { list-style: none; margin: 0; padding: 0; }
    .pt-tree .pt-tree { padding-inline-start: 1.5rem; border-inline-start: 2px solid rgba(0,0,0,.06); margin-inline-start: .6rem; }
    .pt-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .45rem .5rem; border-radius: .5rem; }
    .pt-row:hover { background: rgba(0,0,0,.03); }
    .pt-row:target, li:target > details > summary .pt-row { background: #fff7d6; }
    .pt-tree summary { list-style: none; cursor: pointer; }
    .pt-tree summary::-webkit-details-marker { display: none; }
    .pt-caret { width: 1rem; display: inline-block; text-align: center; transition: transform .15s; }
    details[open] > summary .pt-caret { transform: rotate(-90deg); }
    [dir=ltr] details[open] > summary .pt-caret { transform: rotate(90deg); }
    .pt-chip { font-size: .72rem; padding: .1rem .45rem; border-radius: 999px; background: rgba(0,0,0,.05); white-space: nowrap; }
    .pt-actions { margin-inline-start: auto; display: flex; flex-wrap: wrap; gap: .25rem; }
</style>
<div class="container mx-auto px-4 py-6">
    {{-- Breadcrumbs: what holds the project (e.g. its land), then the project --}}
    <nav class="text-sm mb-2 flex flex-wrap items-center gap-1 tone-muted">
        @foreach($above as $a)
            <a href="{{ route('facility.project-tree.show', $a) }}">{{ $a->title ?: ('#' . $a->id) }}</a>
            @if($a->level)<span class="pt-chip">{{ $a->level->getTranslatedName() }}</span>@endif
            <i class="fas fa-angle-left text-xs"></i>
        @endforeach
        <span class="font-semibold">{{ $root->title }}</span>
    </nav>

    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold"><i class="fas fa-sitemap ml-1 tone-text"></i>{{ __('شجرة المشروع') }}: {{ $root->title }}</h1>
            <div class="flex flex-wrap gap-2 mt-2 text-sm">
                <span class="pt-chip">{{ __('العناصر') }}: {{ $rootTotals['descendants'] }}</span>
                @if($rootTotals['sellable'])
                    <span class="pt-chip">{{ __('وحدات') }}: {{ $rootTotals['sellable'] }}</span>
                    <span class="pt-chip" style="background:#dcfce7">{{ __('متاحة') }}: {{ $rootTotals['available'] }}</span>
                    @if($rootTotals['reserved'])<span class="pt-chip" style="background:#fef9c3">{{ __('محجوزة') }}: {{ $rootTotals['reserved'] }}</span>@endif
                    <span class="pt-chip" style="background:#fee2e2">{{ __('مباعة') }}: {{ $rootTotals['sold'] }}</span>
                @endif
                @if($rootTotals['area'] > 0)<span class="pt-chip">{{ __('المساحة') }}: {{ $fmtArea($rootTotals['area']) }}</span>@endif
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($root->isProject() && \Illuminate\Support\Facades\Route::has('facility.projects.show') && \App\Support\FacilityAccess::canOpen('facility.projects.show') && !$reProject)
                <a href="{{ route('facility.projects.show', $root) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-helmet-safety me-1"></i>{{ __('صفحة المشروع') }}</a>
            @endif
            @if($reProject && \App\Support\FacilityAccess::canOpen('facility.accounting.real-estate.show'))
                <a href="{{ route('facility.accounting.real-estate.show', $reProject) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-city me-1"></i>{{ __('حسابات المشروع والوحدات') }}</a>
            @endif
            @if(\App\Support\FacilityAccess::canOpen('facility.node-levels.index'))
                <a href="{{ route('facility.node-levels.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-layer-group me-1"></i>{{ __('مستويات المشاريع') }}</a>
            @endif
        </div>
    </div>

    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('facility.project-tree.bulk', $root) }}" id="bulkForm">
        @csrf
        <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
            <ul class="pt-tree">
                @include('facility.project-tree._node', ['node' => $root, 'depth' => 0])
            </ul>
        </div>

        {{-- Bulk: N nodes of one level under every ticked node --}}
        <div class="bg-white rounded-lg shadow-sm p-4">
            <h2 class="font-semibold mb-1"><i class="fas fa-layer-group ml-1 tone-text"></i>{{ __('إضافة جماعية') }}</h2>
            <p class="text-xs tone-muted mb-3">{{ __('علم العناصر في الشجرة، واختر ما تضيفه تحت كل واحد منها. الاسم: {n} رقم العنصر و{parent} اسم الأب، مثل: {parent}-{n}') }}</p>
            <div class="flex flex-wrap items-end gap-3 text-sm">
                <label class="flex flex-col"><span>{{ __('أضف') }}</span>
                    <input type="number" name="count" min="1" max="500" value="{{ old('count', 1) }}" class="w-20">
                </label>
                <label class="flex flex-col"><span>{{ __('من نوع') }}</span>
                    <select name="level_id">
                        @foreach($allLevels->where('is_project_root', false) as $l)
                            <option value="{{ $l->id }}" @selected((int) old('level_id') === $l->id)>{{ $l->getTranslatedPluralName() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col"><span>{{ __('صيغة الاسم') }}</span>
                    <input type="text" name="pattern" value="{{ old('pattern', '{n}') }}" class="w-40" dir="ltr">
                </label>
                <label class="flex flex-col"><span>{{ __('يبدأ الترقيم من') }}</span>
                    <input type="number" name="start" min="0" value="{{ old('start', 1) }}" class="w-20">
                </label>
                <label class="flex flex-col"><span>{{ __('عدد الخانات') }}</span>
                    <input type="number" name="pad" min="0" max="6" value="{{ old('pad', 0) }}" class="w-16">
                </label>
                <button class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>{{ __('إضافة تحت المعلم') }}</button>
            </div>
            {{-- The chosen level's fields (shared partial): filled once for every new item; required ones must be filled --}}
            <div id="bulkFields" class="mt-3 text-sm" data-src="{{ route('facility.attributes.by-category', ['format' => 'html']) }}"></div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    // Load a branch's children the first time it is opened (big projects render only their top levels).
    document.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.open) return;
        var ul = d.querySelector(':scope > ul[data-lazy]');
        if (!ul || ul.dataset.loaded) return;
        ul.dataset.loaded = '1';
        ul.innerHTML = '<li class="text-sm tone-muted p-2">' + @json(__('جاري التحميل...')) + '</li>';
        fetch(ul.dataset.lazy, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw r; return r.text(); })
            .then(function (html) { ul.innerHTML = html; })
            .catch(function () { ul.dataset.loaded = ''; ul.innerHTML = '<li class="text-sm text-red-600 p-2">' + @json(__('تعذر التحميل، أعد المحاولة')) + '</li>'; });
    }, true);

    // Bulk add: show the chosen level's fields (kept values survive a level change and a failed save)
    (function () {
        var box = document.getElementById('bulkFields'), form = document.getElementById('bulkForm');
        var level = form && form.querySelector('select[name=level_id]');
        if (!box || !level) return;
        var kept = @json(collect(old('attributes', []))->mapWithKeys(fn ($r, $k) => [($r['attribute_id'] ?? $k) => $r['value'] ?? ''])->all());
        function load() {
            box.querySelectorAll('[name$="[value]"]').forEach(function (el) { var m = el.name.match(/attributes\[(\d+)\]/); if (m) kept[m[1]] = el.value; });
            var q = new URLSearchParams({ level_id: level.value });
            Object.keys(kept).forEach(function (k) { q.append('values[' + k + ']', kept[k] == null ? '' : kept[k]); });
            fetch(box.dataset.src + '&' + q.toString(), { headers: { 'Accept': 'text/html' } })
                .then(function (r) { if (!r.ok) throw r; return r.text(); })
                .then(function (html) { box.innerHTML = html; if (!box.querySelector('[name$="[value]"]')) box.innerHTML = ''; })
                .catch(function () { box.innerHTML = ''; });
        }
        level.addEventListener('change', load);
        load();
    })();
</script>
@endpush

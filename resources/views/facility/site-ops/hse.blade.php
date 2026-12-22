@extends('facility.layouts.app')

@section('title', __('الجودة والسلامة'))

@php
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'hse.edit');
    $incTypes = \App\Support\SiteLabels::map(\App\Support\SiteLabels::INCIDENT_TYPES);
    $pname = fn ($id) => ($p = $projects->get($id)) ? ($p->title ?: '#' . $id) : '—';
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('الجودة والسلامة') }}</h1>
        <p class="text-sm">{{ __('مؤشرات السلامة لكل المشاريع، قوائم الفحص، وتقارير عدم المطابقة المفتوحة. التسجيل يكون من صفحة الموقع لكل مشروع.') }}</p>
    </div>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @include('facility.site-ops._kpis', ['kpis' => $kpis])

    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="font-semibold mb-3">{{ __('تقارير عدم المطابقة المفتوحة') }}</h3>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('المسؤول') }}</th><th>{{ __('موعد المعالجة') }}</th></tr></thead>
                <tbody>
                @forelse($ncrs as $n)
                    <tr><td><a href="{{ route('facility.projects.site', [$n->product_id, 'tab' => 'hse']) }}">{{ $n->ref }}</a></td><td class="text-xs">{{ $pname($n->product_id) }}</td><td>{{ $n->tr('title') }}</td>
                        <td class="text-xs">{{ $n->subcontract?->tr('subcontractor_name') ?? __('الشركة') }}</td>
                        <td class="text-xs {{ $n->is_overdue ? 'tone-text font-semibold' : '' }}">{{ $n->due_date?->format('Y-m-d') ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted py-4">{{ __('لا توجد تقارير مفتوحة') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="font-semibold mb-3">{{ __('آخر الحوادث') }}</h3>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('النوع') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse($incidents as $i)
                    <tr><td>{{ $i->ref }}</td><td class="text-xs">{{ $pname($i->product_id) }}</td><td class="text-xs">{{ $incTypes[$i->type] ?? $i->type }}</td><td>{{ $i->tr('title') }}</td><td class="text-xs">{{ \App\Support\SiteLabels::status($i->status) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted py-4">{{ __('لا توجد حوادث مسجلة') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="font-semibold">{{ __('قوائم الفحص') }}</h3>
                <p class="text-xs tone-muted mt-1">{{ __('قوائم جاهزة تستخدم عند الفحص والاستلام في الموقع') }}</p>
            </div>
            @if($templates->count())
                <span class="text-xs tone-muted">{{ $templates->count() }} {{ __('قائمة') }}</span>
            @endif
        </div>
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3 mb-5">
            @forelse($templates as $t)
                <div class="rounded-lg border p-3 flex flex-col {{ $t->is_active ? '' : 'opacity-50' }}" style="border-color:var(--brand-border)">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold text-sm">{{ $t->tr('name') }}</p>
                        <span class="text-[11px] px-2 py-0.5 rounded-full whitespace-nowrap {{ $t->kind === 'quality' ? 'bg-indigo-50 text-indigo-700' : 'bg-emerald-50 text-emerald-700' }}">
                            {{ $t->kind === 'quality' ? __('جودة') : __('سلامة') }}
                        </span>
                    </div>
                    <ul class="text-xs list-disc ps-4 my-2 space-y-1 tone-muted flex-1">@foreach($t->items as $it)<li>{{ $it->tr('text') }}</li>@endforeach</ul>
                    <div class="flex items-center justify-between mt-1">
                        <span class="text-[11px] tone-muted">{{ $t->items->count() }} {{ __('بند') }}</span>
                        @if($canEdit)<form method="POST" action="{{ route('facility.hse.templates.toggle', $t) }}">@csrf<button class="btn btn-sm btn-outline-primary">{{ $t->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>@endif
                    </div>
                </div>
            @empty
                <p class="text-sm tone-muted">{{ __('لا توجد قوائم فحص بعد — أنشئ أول قائمة من النموذج أدناه') }}</p>
            @endforelse
        </div>
        @if($canEdit)
        <div class="border-t pt-4" style="border-color:var(--brand-border)">
            <h4 class="text-sm font-semibold mb-3">{{ __('إنشاء قائمة جديدة') }}</h4>
            <form method="POST" action="{{ route('facility.hse.templates.store') }}" class="grid md:grid-cols-3 gap-4">
                @csrf
                <div class="md:col-span-2">
                    @include('components.translations-repeater', [
                        'id' => 'tr_tpl_new',
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم القائمة'), 'requiredFirst' => true, 'placeholder' => __('مثال: استلام حديد التسليح قبل الصب')]],
                        'items' => [],
                        'maxItems' => count(config('locales.available', [])) ?: null,
                    ])
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">{{ __('النوع') }}</label>
                    <select name="kind" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="quality">{{ __('جودة') }}</option>
                        <option value="safety">{{ __('سلامة') }}</option>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-sm text-gray-600 mb-1">{{ __('البنود') }}</label>
                    <div id="checklistItems" class="space-y-2">
                        <div class="flex items-center gap-2">
                            <input type="text" name="items[]" required placeholder="{{ __('مثال: مطابقة قطر الحديد للمخططات') }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                    </div>
                    <button type="button" onclick="addChecklistItem()" class="mt-2 inline-flex items-center gap-1 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-medium py-1.5 px-3 rounded-md">
                        <i class="fas fa-plus"></i> {{ __('إضافة بند') }}
                    </button>
                </div>
                <div class="md:col-span-3">
                    <button class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('إضافة القائمة') }}</button>
                </div>
            </form>
        </div>
        <script>
        function addChecklistItem() {
            const box = document.getElementById('checklistItems');
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2';
            row.innerHTML = `
                <input type="text" name="items[]" placeholder="{{ __('بند جديد...') }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 px-1" title="{{ __('حذف البند') }}"><i class="fas fa-times"></i></button>`;
            box.appendChild(row);
            row.querySelector('input').focus();
        }
        </script>
        @endif
    </div>
</div>
@endsection

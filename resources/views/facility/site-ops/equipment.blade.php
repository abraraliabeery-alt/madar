@extends('facility.layouts.app')

@section('title', __('المعدات والآليات'))

@php
    $fmt = fn ($v, $d = 2) => number_format((float) $v, $d);
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'equipment.edit');
    $cats = \App\Support\SiteLabels::map(\App\Support\SiteLabels::EQUIPMENT_CATEGORIES);
    $statuses = \App\Support\SiteLabels::map(\App\Support\SiteLabels::EQUIPMENT_STATUSES);
    $mTypes = ['preventive' => __('صيانة دورية'), 'repair' => __('إصلاح'), 'inspection' => __('فحص')];
    $pname = fn ($id) => ($p = $projects->get($id)) ? ($p->title ?: '#' . $id) : '#' . $id;
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('المعدات والآليات') }}</h1>
        <p class="text-sm">{{ __('سجل المعدات، ساعات التشغيل وتوزيع تكلفتها على المشاريع، والصيانة الدورية') }}</p>
    </div>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="GET" class="flex flex-wrap gap-2 items-end mb-4">
        <div><label>{{ __('من') }}</label><input type="date" name="from" value="{{ $from }}"></div>
        <div><label>{{ __('إلى') }}</label><input type="date" name="to" value="{{ $to }}"></div>
        <button class="btn btn-outline-primary">{{ __('عرض') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr>
                <th>{{ __('الرمز') }}</th><th>{{ __('المعدة') }}</th><th>{{ __('الملكية') }}</th><th>{{ __('سعر الساعة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('العداد') }}</th>
                <th>{{ __('ساعات الفترة') }}</th><th>{{ __('الاستغلال') }}</th><th>{{ __('محمل على المشاريع') }}</th><th>{{ __('الصيانة') }}</th><th>{{ __('توزيع التكلفة') }}</th><th></th>
            </tr></thead>
            <tbody>
            @forelse($equipment as $e)
                @php $r = $report[$e->id] ?? null; $due = $e->isServiceDue(); @endphp
                <tr>
                    <td>{{ $e->code }}</td>
                    <td>{{ $e->tr('name') }}<p class="text-[11px] tone-muted">{{ $cats[$e->category] ?? '' }} {{ $e->plate_number }} @if($e->currentProject)· {{ $e->currentProject->title }}@endif</p></td>
                    <td class="text-xs">{{ $e->ownership === 'owned' ? __('مملوكة') : __('مستأجرة') }}</td>
                    <td>{{ $fmt($e->hourly_rate) }}</td>
                    <td class="text-xs">{{ $statuses[$e->status] ?? $e->status }}</td>
                    <td class="{{ $due ? 'tone-text font-semibold' : '' }}">{{ $qty($e->meter_hours) }}@if($due)<p class="text-[11px]"><i class="fas fa-wrench"></i> {{ __('مستحقة صيانة') }}</p>@endif</td>
                    <td>{{ $r ? $qty($r['hours']) : '—' }}</td>
                    <td>{{ $r ? $r['utilisation'] . '%' : '—' }}</td>
                    <td>{{ $r ? $fmt($r['charged']) : '—' }}</td>
                    <td>{{ isset($r['maintenance']) ? $fmt($r['maintenance']) : '—' }}</td>
                    <td class="text-[11px]">@foreach($r['projects'] ?? [] as $pid => $x)<div>{{ $pname($pid) }}: {{ $qty($x['hours']) }} {{ __('ساعة') }} · {{ $fmt($x['cost'], 0) }}</div>@endforeach</td>
                    <td class="whitespace-nowrap">
                        @if($canEdit)
                        <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('صيانة / تعديل') }}</summary>
                            <form method="POST" action="{{ route('facility.equipment.maintenance.store', $e) }}" class="grid gap-1 mt-2 p-2 rounded border" style="border-color:var(--brand-border);min-width:16rem">@csrf
                                <p class="text-xs font-semibold">{{ __('تسجيل صيانة') }}</p>
                                <select name="type">@foreach($mTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                <input type="date" name="maintenance_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                                @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('الوصف'), 'requiredFirst' => true]]])
                                <input type="number" step="0.1" name="meter_hours" placeholder="{{ __('قراءة العداد') }}" value="{{ $e->meter_hours }}">
                                <input type="number" step="0.01" name="cost" placeholder="{{ __('التكلفة قبل الضريبة') }}">
                                <input type="number" step="0.01" name="vat_amount" placeholder="{{ __('الضريبة') }}">
                                <select name="paid_from"><option value="1100">{{ __('الصندوق (1100)') }}</option><option value="1200">{{ __('البنك (1200)') }}</option><option value="2100">{{ __('آجل على مورد (2100)') }}</option></select>
                                <input type="date" name="next_due_date" title="{{ __('موعد الصيانة القادمة') }}">
                                <button class="btn btn-sm btn-primary">{{ __('حفظ الصيانة') }}</button>
                            </form>
                            <form method="POST" action="{{ route('facility.equipment.update', $e) }}" class="grid gap-1 mt-2 p-2 rounded border" style="border-color:var(--brand-border)">@csrf @method('PUT')
                                <p class="text-xs font-semibold">{{ __('تعديل البيانات') }}</p>
                                @include('components.translations-repeater', [
                                    'id' => 'tr_eq_'.$e->id,
                                    'locales' => config('locales.available', []),
                                    'namePrefix' => 'translations',
                                    'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('الاسم'), 'requiredFirst' => true]],
                                    'items' => $e->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all(),
                                    'maxItems' => count(config('locales.available', [])) ?: null,
                                ])
                                <input name="code" value="{{ $e->code }}" required>
                                <select name="category">@foreach($cats as $k => $l)<option value="{{ $k }}" @selected($e->category === $k)>{{ $l }}</option>@endforeach</select>
                                <input name="plate_number" value="{{ $e->plate_number }}" placeholder="{{ __('رقم اللوحة') }}">
                                <select name="ownership"><option value="owned" @selected($e->ownership === 'owned')>{{ __('مملوكة') }}</option><option value="rented" @selected($e->ownership === 'rented')>{{ __('مستأجرة') }}</option></select>
                                <input type="number" step="0.01" name="hourly_rate" value="{{ $e->hourly_rate }}" required>
                                <select name="status">@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected($e->status === $k)>{{ $l }}</option>@endforeach</select>
                                <input type="number" name="service_interval_hours" value="{{ $e->service_interval_hours }}" placeholder="{{ __('الصيانة كل (ساعة)') }}">
                                <button class="btn btn-sm btn-outline-primary">{{ __('حفظ') }}</button>
                            <x-custom-fields entity="equipment" :model="$e" /></form>
                        </details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-center tone-muted py-6">{{ __('لا توجد معدات مسجلة') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="grid lg:grid-cols-2 gap-6">
        @if($canEdit)
        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="font-semibold mb-3">{{ __('إضافة معدة') }}</h3>
            <form method="POST" action="{{ route('facility.equipment.store') }}" class="grid grid-cols-2 gap-2">
                @csrf
                <div class="col-span-2">
                    @include('components.translations-repeater', [
                        'id' => 'tr_eq_new',
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('الاسم'), 'requiredFirst' => true]],
                        'items' => [],
                        'maxItems' => count(config('locales.available', [])) ?: null,
                    ])
                </div>
                <div><label>{{ __('الرمز') }}</label><input name="code" class="w-full" required placeholder="EQ-01"></div>
                <div><label>{{ __('الفئة') }}</label><select name="category" class="w-full">@foreach($cats as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div><label>{{ __('رقم اللوحة') }}</label><input name="plate_number" class="w-full"></div>
                <div><label>{{ __('الملكية') }}</label><select name="ownership" class="w-full"><option value="owned">{{ __('مملوكة') }}</option><option value="rented">{{ __('مستأجرة') }}</option></select></div>
                <div><label>{{ __('سعر الساعة على المشاريع') }}</label><input type="number" step="0.01" min="0" name="hourly_rate" class="w-full" required></div>
                <div><label>{{ __('قراءة العداد') }}</label><input type="number" step="0.1" min="0" name="meter_hours" class="w-full"></div>
                <div><label>{{ __('الصيانة كل (ساعة)') }}</label><input type="number" min="0" name="service_interval_hours" class="w-full"></div>
                <div class="col-span-2"><button class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
            <div class="col-span-2"><x-custom-fields entity="equipment" /></div></form>
            <p class="text-[11px] tone-muted mt-2">{{ __('سعر الساعة يحمل على المشروع مع كل ساعة تشغيل. للمعدة المستأجرة: إذا كانت فاتورة الإيجار تسجل كمشتريات على المشروع فلا تسجل ساعاتها هنا حتى لا تتكرر التكلفة.') }}</p>
        </div>
        @endif
        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="font-semibold mb-3">{{ __('آخر أعمال الصيانة') }}</h3>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المعدة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الوصف') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('القادمة') }}</th></tr></thead>
                <tbody>
                @forelse($maintenances as $m)
                    <tr><td>{{ $m->maintenance_date->format('Y-m-d') }}</td><td>{{ $m->equipment->code }}</td><td class="text-xs">{{ $mTypes[$m->type] ?? $m->type }}</td><td>{{ $m->tr('description') }}</td><td>{{ (float) $m->cost ? $fmt($m->cost) : '—' }}</td>
                        <td class="text-xs {{ $m->next_due_date && $m->next_due_date->lt(today()->addDays(7)) ? 'tone-text font-semibold' : '' }}">{{ $m->next_due_date?->format('Y-m-d') ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted py-4">{{ __('لا توجد صيانة مسجلة') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

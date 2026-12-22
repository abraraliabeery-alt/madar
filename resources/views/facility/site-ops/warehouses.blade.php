@extends('facility.layouts.app')

@section('title', __('المستودعات'))

@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit');
    $whName = fn ($w) => $w ? $w->code . ' — ' . $w->tr('name') : __('المستودع الرئيسي');
    $reasons = ['receipt' => __('استلام'), 'issue' => __('صرف'), 'transfer' => __('تحويل'), 'count' => __('تسوية جرد'), 'return' => __('مرتجع')];
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('المستودعات') }}</h1>
            <p class="text-sm">{{ __('المخزون في كل مستودع، التحويل بين المستودعات، والجرد الفعلي وتسوية الفروقات') }}</p>
        </div>
        <a href="{{ route('facility.procurement.inventory') }}" class="btn btn-outline-primary btn-sm">{{ __('المخزون وصرف المواد') }}</a>
    </div>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="flex flex-wrap gap-2 mb-6" data-no-unify>
        <a href="{{ route('facility.warehouses.index', ['warehouse' => 'main']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ $selected === 'main' ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ $selected === 'main' ? 'color:var(--brand-bg) !important' : '' }}"><i class="fas fa-warehouse"></i>{{ __('المستودع الرئيسي') }}</a>
        @foreach($warehouses as $w)
            <a href="{{ route('facility.warehouses.index', ['warehouse' => $w->id]) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ (string) $selected === (string) $w->id ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none;{{ (string) $selected === (string) $w->id ? 'color:var(--brand-bg) !important' : '' }}"><i class="fas fa-boxes-stacked"></i>{{ $whName($w) }}@if($w->project)<span class="text-[11px]">· {{ $w->project->title }}</span>@endif</a>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-3 gap-6 mb-6">
        <div class="lg:col-span-2 bg-white rounded-lg shadow-sm p-4">
            <h3 class="font-semibold mb-3">{{ __('الرصيد في') }} {{ $whName($warehouses->firstWhere('id', $warehouseId)) }}</h3>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th>{{ __('الكمية') }}</th></tr></thead>
                <tbody>
                @forelse($stock as $s)
                    <tr><td>{{ $s->description }}</td><td>{{ $s->unit }}</td><td class="{{ $s->stock < 0 ? 'tone-text font-semibold' : '' }}">{{ $qty($s->stock) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center tone-muted py-4">{{ __('المستودع فاضي') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            <h3 class="font-semibold mt-6 mb-3">{{ __('آخر الحركات') }}</h3>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('وارد/صادر') }}</th><th>{{ __('السبب') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('ملاحظات') }}</th></tr></thead>
                <tbody>
                @forelse($movements as $m)
                    <tr><td class="text-xs">{{ $m->created_at->format('Y-m-d') }}</td><td>{{ $m->description }}</td><td>{{ $m->type === 'in' ? '+' : '−' }}{{ $qty($m->quantity) }} {{ $m->unit }}</td>
                        <td class="text-xs">{{ $reasons[$m->reason] ?? ($m->purchase_order_item_id ? __('استلام') : ($m->type === 'out' ? __('صرف') : '—')) }}</td><td class="text-xs">{{ $m->product?->title ?? '—' }}</td><td class="text-xs">{{ $m->notes }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted py-4">{{ __('لا توجد حركات') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="space-y-6">
            @if($canEdit)
            <div class="bg-white rounded-lg shadow-sm p-4">
                <h3 class="font-semibold mb-3">{{ __('تحويل بين المستودعات') }}</h3>
                <form method="POST" action="{{ route('facility.warehouses.transfer') }}" class="grid gap-2">@csrf
                    <div class="grid grid-cols-2 gap-2">
                        <div><label>{{ __('من') }}</label><select name="from" class="w-full"><option value="main" @selected($selected === 'main')>{{ __('المستودع الرئيسي') }}</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) $selected === (string) $w->id)>{{ $whName($w) }}</option>@endforeach</select></div>
                        <div><label>{{ __('إلى') }}</label><select name="to" class="w-full"><option value="main">{{ __('المستودع الرئيسي') }}</option>@foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $whName($w) }}</option>@endforeach</select></div>
                    </div>
                    <div><label>{{ __('الصنف') }}</label>
                        <select name="description" class="w-full" required onchange="this.form.unit.value=this.selectedOptions[0].dataset.unit||''">
                            <option value="">—</option>@foreach($items as $it)<option value="{{ $it->description }}" data-unit="{{ $it->unit }}">{{ $it->description }} @if($it->unit)({{ $it->unit }})@endif</option>@endforeach
                        </select><input type="hidden" name="unit"></div>
                    <div><label>{{ __('الكمية') }}</label><input type="number" step="0.001" min="0.001" name="quantity" class="w-full" required></div>
                    <button class="btn btn-primary">{{ __('تحويل') }}</button>
                </form>
            </div>
            <div class="bg-white rounded-lg shadow-sm p-4">
                <h3 class="font-semibold mb-3">{{ __('جرد فعلي') }}</h3>
                <form method="POST" action="{{ route('facility.warehouses.counts.store') }}" class="grid grid-cols-2 gap-2 items-end">@csrf
                    <input type="hidden" name="warehouse" value="{{ $selected }}">
                    <div><label>{{ __('تاريخ الجرد') }}</label><input type="date" name="count_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="w-full"></div>
                    <button class="btn btn-outline-primary">{{ __('بدء جرد هذا المستودع') }}</button>
                </form>
                <table class="w-full text-sm mt-3">
                    @foreach($counts as $c)
                        <tr><td><a href="{{ route('facility.warehouses.counts.show', $c) }}">#{{ $c->id }}</a></td><td class="text-xs">{{ $whName($c->warehouse) }}</td><td class="text-xs">{{ $c->count_date->format('Y-m-d') }}</td><td class="text-xs {{ $c->status === 'draft' ? 'tone-text' : '' }}">{{ \App\Support\SiteLabels::status($c->status) }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="bg-white rounded-lg shadow-sm p-4">
                <h3 class="font-semibold mb-3">{{ __('مستودع جديد') }}</h3>
                <form method="POST" action="{{ route('facility.warehouses.store') }}" class="grid gap-2">@csrf
                    @include('components.translations-repeater', [
                        'id' => 'tr_wh_new',
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم المستودع'), 'requiredFirst' => true]],
                        'items' => [],
                        'maxItems' => count(config('locales.available', [])) ?: null,
                    ])
                    <select name="product_id"><option value="">{{ __('مستودع عام') }}</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ __('مستودع موقع') }}: {{ $p->title }}</option>@endforeach</select>
                    <button class="btn btn-primary">{{ __('إضافة') }}</button>
                </form>
            </div>
            @endif
        </div>
    </div>
    <p class="text-xs tone-muted">{{ __('المواد تحمل على المشروع عند الشراء، لذلك المستودعات والجرد يتابعون الكميات فقط ولا يغيرون القيود.') }}</p>
</div>
@endsection

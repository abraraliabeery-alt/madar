@extends('facility.layouts.app')

@section('title', $order->number)

@php
    $projectName = $order->projectTitle();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.') ?: '0';
    $danger = ['quality_fail', 'cancel'];
    $canProduce = $order->status === 'in_production' && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.factory');
@endphp

@section('content')
<div class="p-6 max-w-5xl">
    <div class="flex items-start justify-between mb-6 flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $order->number }} — {{ $order->title }} <x-audit-link :model="$order" class="text-xs font-normal tone-muted ms-2" /></h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الحالة') }}: <strong>{{ $order->statusLabel() }}</strong> · {{ __('الإنجاز') }}: <strong>{{ $order->progress() }}%</strong></p>
        </div>
        <div class="flex gap-2">
            @if($order->isEditable() && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit'))
                <a href="{{ route('facility.workorders.edit', $order) }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold hover:bg-gray-50">{{ __('تعديل') }}</a>
            @endif
            <a href="{{ route('facility.workorders.pdf', $order) }}" target="_blank" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold hover:bg-gray-50">{{ __('تحميل PDF') }}</a>
            <a href="{{ route('facility.workorders.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('القائمة') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm space-y-2">
            <div class="flex justify-between"><span class="text-gray-500">{{ __('العميل') }}</span><span>{{ $order->client_name ?: '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('الأولوية') }}</span><span>{{ __(\App\Models\WorkOrder::PRIORITIES[$order->priority] ?? $order->priority) }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('العينة المعتمدة') }}</span>
                <span>@if($order->sample)<a class="text-indigo-600 hover:underline" href="{{ route('facility.samples.show', $order->sample) }}">{{ $order->sample->number }}</a>@else — @endif</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('المشروع') }}</span><span>{{ $projectName ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('المسؤول عن التنفيذ') }}</span><span>{{ $order->assignee?->name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">{{ __('تاريخ الاستحقاق') }}</span><span>{{ $order->due_date?->format('Y-m-d') ?? '—' }}</span></div>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-5 text-sm">
            <div class="text-gray-500 mb-1">{{ __('الوصف') }}</div>
            <p class="text-gray-800 whitespace-pre-line">{{ $order->description ?: '—' }}</p>
        </div>
    </div>

    <x-custom-fields-view :model="$order" />

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr><th class="px-4 py-3">{{ __('البند') }}</th><th class="px-4 py-3">{{ __('المطلوب') }}</th><th class="px-4 py-3">{{ __('المنتج') }}</th><th class="px-4 py-3">{{ __('المتبقي') }}</th>@if($canProduce)<th class="px-4 py-3">{{ __('تسجيل إنتاج') }}</th>@endif</tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($order->items as $item)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-gray-800">
                            {{ $item->description }}
                            @if($item->recipe)
                                <div class="text-xs font-normal text-gray-400 mt-1">{{ __('وصفة') }}: {{ $item->recipe->name }} ({{ $item->recipe->items->count() }} {{ __('مادة') }})</div>
                                @if($canProduce)
                                    <form method="POST" action="{{ route('facility.workorders.issue-recipe', [$order, $item]) }}" class="flex gap-1 mt-1 items-center">
                                        @csrf
                                        <input type="number" step="0.001" min="0.001" name="units" required class="w-16 px-1 py-0.5 border border-gray-300 rounded text-xs" placeholder="0">
                                        <button class="px-2 py-0.5 bg-gray-700 text-white rounded text-xs">{{ __('صرف مواد الوصفة') }}</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $fmt($item->quantity) }} {{ $item->unit }}</td>
                        <td class="px-4 py-3">{{ $fmt($item->produced_qty) }}</td>
                        <td class="px-4 py-3">{{ $fmt($item->remaining()) }}</td>
                        @if($canProduce)
                            <td class="px-4 py-3">
                                @if($item->remaining() > 0)
                                    <form method="POST" action="{{ route('facility.workorders.production', $order) }}" class="flex gap-2">
                                        @csrf
                                        <input type="hidden" name="item_id" value="{{ $item->id }}">
                                        <input type="number" step="0.001" min="0.001" max="{{ $item->remaining() }}" name="quantity" required class="w-24 px-2 py-1 border border-gray-300 rounded">
                                        <input type="text" name="note" maxlength="500" placeholder="{{ __('ملاحظة') }}" class="w-32 px-2 py-1 border border-gray-300 rounded">
                                        <button class="px-3 py-1 bg-indigo-600 text-white rounded text-xs">{{ __('تسجيل') }}</button>
                                    </form>
                                @else
                                    <span class="text-xs text-green-600">{{ __('مكتمل') }}</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @php $canMaterials = in_array($order->status, ['in_production', 'quality_check', 'completed', 'delivered'], true) && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.factory'); @endphp
    @if($canMaterials || $materials->count())
        <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('المواد المصروفة') }}</h2>
            @if($canMaterials)
                <form method="POST" action="{{ route('facility.workorders.materials', $order) }}" class="grid grid-cols-1 md:grid-cols-7 gap-3 mb-4 items-end">
                    @csrf
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('الإجراء') }}</label>
                        <select name="move" class="w-full px-2 py-2 border border-gray-300 rounded-lg">
                            <option value="issue">{{ __('صرف مواد') }}</option>
                            <option value="return">{{ __('إرجاع للمخزن') }}</option>
                            <option value="remnant">{{ __('تسجيل بواق') }}</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-gray-500 mb-1">{{ __('المادة') }}</label>
                        <input name="description" list="stockItems" required maxlength="255" class="w-full px-2 py-2 border border-gray-300 rounded-lg" placeholder="{{ __('اسم المادة') }}">
                        <datalist id="stockItems">
                            @foreach($stockItems as $st)<option value="{{ $st->description }}">{{ rtrim(rtrim(number_format((float) $st->stock, 3, '.', ''), '0'), '.') }} {{ $st->unit }}</option>@endforeach
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('الوحدة') }}</label>
                        <input name="unit" list="stockUnits" maxlength="20" placeholder="{{ __('أي وحدة: متر، حبة، كرتون...') }}" class="w-full px-2 py-2 border border-gray-300 rounded-lg">
                        <datalist id="stockUnits">
                            @foreach($knownUnits as $u)<option value="{{ $u }}">@endforeach
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('الكمية') }}</label>
                        <input type="number" step="0.001" min="0.001" name="quantity" required class="w-full px-2 py-2 border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('تكلفة الوحدة') }}</label>
                        <input type="number" step="0.0001" min="0" name="unit_cost" placeholder="{{ __('اختياري') }}" class="w-full px-2 py-2 border border-gray-300 rounded-lg">
                    </div>
                    @if($warehouses->count())
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">{{ __('المستودع') }}</label>
                            <select name="warehouse_id" class="w-full px-2 py-2 border border-gray-300 rounded-lg">
                                <option value="">{{ __('الرئيسي') }}</option>
                                @foreach($warehouses as $wh)<option value="{{ $wh->id }}">{{ $wh->name() }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div><input name="note" maxlength="500" placeholder="{{ __('ملاحظة') }}" class="w-full px-2 py-2 border border-gray-300 rounded-lg"></div>
                    <div><button class="w-full px-3 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('تنفيذ') }}</button></div>
                </form>
            @endif
            @if($materials->count())
                <ul class="text-sm divide-y divide-gray-100">
                    @foreach($materials as $m)
                        <li class="py-2 flex justify-between flex-wrap gap-2">
                            <span>
                                <strong>{{ $m->description }}</strong> — {{ rtrim(rtrim(number_format((float) $m->quantity, 3, '.', ''), '0'), '.') }} {{ $m->unit }}
                                <span class="px-2 py-0.5 rounded text-xs {{ $m->type === 'out' ? 'bg-red-50 text-red-700' : ($m->reason === 'remnant' ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700') }}">{{ __(\App\Services\WorkOrderService::MATERIAL_MOVES[$m->reason] ?? ($m->type === 'out' ? 'صرف مواد' : 'إرجاع للمخزن')) }}</span>
                                @if($m->warehouse)<span class="text-xs text-gray-500">· {{ $m->warehouse->name() }}</span>@endif
                                @if($m->unit_cost)<span class="text-xs text-gray-500">· {{ number_format((float) $m->unit_cost * (float) $m->quantity, 2) }} {{ __('ر.س') }}</span>@endif
                            </span>
                            <span class="text-xs text-gray-500">{{ $m->creator?->name ?? '—' }} · {{ $m->created_at?->format('Y-m-d H:i') }}@if($m->notes) · {{ $m->notes }}@endif</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-gray-400">{{ __('لم تصرف مواد بعد') }}</p>
            @endif
        </div>
    @endif

    @if(count($actions))
        <form method="POST" action="{{ route('facility.workorders.transition', $order) }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
            @csrf
            <h2 class="font-bold text-gray-700 mb-3">{{ __('الإجراء التالي') }}</h2>
            <textarea name="note" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg mb-3" placeholder="{{ __('ملاحظة أو سبب (إلزامي عند الرفض أو الإلغاء)') }}"></textarea>
            <div class="flex flex-wrap gap-2">
                @foreach($actions as $a)
                    <button type="submit" name="action" value="{{ $a }}" class="px-4 py-2 rounded-lg text-sm font-semibold {{ in_array($a, $danger, true) ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">{{ \App\Services\WorkOrderService::label($a) }}</button>
                @endforeach
            </div>
        </form>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('سجل الإنتاج') }}</h2>
            @forelse($order->productions as $p)
                <div class="text-sm border-b border-gray-100 py-2">
                    <strong>{{ $fmt($p->quantity) }}</strong> — {{ $p->item?->description }}
                    <div class="text-xs text-gray-500">{{ $p->user?->name ?? '—' }} · {{ $p->created_at?->format('Y-m-d H:i') }}@if($p->note) · {{ $p->note }}@endif</div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لم يسجل إنتاج بعد') }}</p>
            @endforelse
        </div>
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-3">{{ __('سجل الحركة') }}</h2>
            <ul class="space-y-3 text-sm">
                @foreach($order->events->reverse() as $e)
                    <li class="border-r-2 border-indigo-200 pr-3">
                        <div class="font-semibold text-gray-800">{{ $e->action === 'created' ? __('إنشاء الطلب') : \App\Services\WorkOrderService::label($e->action) }}
                            <span class="text-xs font-normal text-gray-500">→ {{ __(\App\Models\WorkOrder::STATUSES[$e->to_status] ?? $e->to_status) }}</span></div>
                        <div class="text-xs text-gray-500">{{ $e->user?->name ?? '—' }} · {{ $e->created_at?->format('Y-m-d H:i') }}</div>
                        @if($e->note)<div class="text-gray-600 mt-1">{{ $e->note }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    @if($order->status === 'draft' && \App\Support\FacilityAccess::can(auth()->user(), 'workorders.edit'))
        <form method="POST" action="{{ route('facility.workorders.destroy', $order) }}" class="mt-4" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المسودة؟')) }})">
            @csrf @method('DELETE')
            <button class="text-sm text-red-600 hover:underline">{{ __('حذف المسودة') }}</button>
        </form>
    @endif
</div>
@endsection

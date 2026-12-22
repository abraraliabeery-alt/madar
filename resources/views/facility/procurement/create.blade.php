@extends('facility.layouts.app')

@section('title', __('أمر شراء جديد'))

@section('content')
<div class="p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('أمر شراء جديد') }}</h1>

    <form method="POST" action="{{ route('facility.procurement.store') }}" class="bg-white rounded-lg shadow-sm">
        @csrf
        <div class="p-5 border-b space-y-4">
            <h2 class="font-bold text-gray-700">{{ __('بيانات الأمر') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    @include('components.translations-repeater', [
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'fields' => [
                            ['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true],
                            ['key' => 'description', 'label' => __('وصف / ملاحظات'), 'type' => 'textarea', 'rows' => 2],
                        ],
                    ])
                    @error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">{{ __('المورد / المصنع / مقاول الباطن') }}</label>
                    <select name="supplier_facility_id" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">{{ __('— اختر —') }}</option>
                        @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" @selected(old('supplier_facility_id') == $s->id)>{{ $s->name ?? __('مورد #').$s->id }}</option>
                        @endforeach
                    </select>
                    @if($localSuppliers->isNotEmpty())
                    <select name="supplier_id" class="w-full rounded-lg border-gray-300 text-sm mt-2 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">{{ __('— أو من سجل الموردين —') }}</option>
                        @foreach($localSuppliers as $s)
                        <option value="{{ $s->id }}" @selected(old('supplier_id', request('supplier_id')) == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    @endif
                    <a href="{{ route('facility.suppliers.index') }}" class="text-xs text-indigo-600 hover:underline">{{ __('سجل الموردين') }}</a>
                    <details class="mt-2" @if(old('supplier_name')) open @endif>
                        <summary class="text-xs text-gray-500 cursor-pointer">{{ __('مورد محلي غير موجود في القائمة؟') }}</summary>
                        <div class="grid grid-cols-2 gap-2 mt-2">
                            <input name="supplier_name" value="{{ old('supplier_name') }}" placeholder="{{ __('اسم المورد') }}" class="w-full rounded-lg border-gray-300 text-sm">
                            <input name="supplier_phone" value="{{ old('supplier_phone') }}" placeholder="{{ __('جوال المورد') }}" dir="ltr" class="w-full rounded-lg border-gray-300 text-sm">
                        </div>
                    </details>
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">{{ __('المشروع المرتبط') }}</label>
                    <select name="product_id" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">{{ __('— بدون —') }}</option>
                        @foreach($projects as $p)
                        <option value="{{ $p->id }}" @selected(old('product_id', request('product_id')) == $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #').$p->id }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('تاريخ الاستحقاق') }}</label>
                        <input type="date" name="due_date" value="{{ old('due_date') }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('الضريبة %') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', 15) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                </div>
            </div>
        </div>

        <div class="p-5 border-b">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold text-gray-700">{{ __('بنود الكميات') }}</h2>
                <button type="button" onclick="addItem()" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ بند') }}</button>
            </div>
            <div class="hidden md:grid grid-cols-12 gap-2 text-xs tone-muted mb-1 px-1">
                <div class="col-span-5">{{ __('اسم البند') }}</div>
                <div class="col-span-2">{{ __('الوحدة') }}</div>
                <div class="col-span-2">{{ __('الكمية') }}</div>
                <div class="col-span-2">{{ __('سعر الوحدة') }}</div>
                <div class="col-span-1"></div>
            </div>
            <div id="items" class="space-y-3">
                <div class="grid grid-cols-4 md:grid-cols-12 gap-2 item-row">
                    <input name="items[0][description]" placeholder="{{ __('اسم البند') }}" required class="col-span-4 md:col-span-5 rounded-lg border-gray-300 text-sm">
                    <input name="items[0][unit]" placeholder="{{ __('الوحدة') }}" class="col-span-2 rounded-lg border-gray-300 text-sm">
                    <input name="items[0][quantity]" type="number" step="0.001" min="0.001" placeholder="{{ __('الكمية') }}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
                    <input name="items[0][unit_price]" type="number" step="0.01" min="0" placeholder="{{ __('سعر الوحدة') }}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
                    <button type="button" onclick="this.closest('.item-row').remove()" class="col-span-2 md:col-span-1 text-red-500 text-lg">×</button>
                </div>
            </div>
            @error('items')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
        </div>

        <div class="px-5"><x-custom-fields entity="purchase_order" /></div>

        <div class="p-5 flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ الأمر') }}</button>
            <a href="{{ route('facility.procurement.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>

<script>
let i = 1;
function addItem() {
    const row = document.createElement('div');
    row.className = 'grid grid-cols-4 md:grid-cols-12 gap-2 item-row';
    row.innerHTML = `
        <input name="items[${i}][description]" placeholder="${@js(__('اسم البند'))}" required class="col-span-4 md:col-span-5 rounded-lg border-gray-300 text-sm">
        <input name="items[${i}][unit]" placeholder="${@js(__('الوحدة'))}" class="col-span-2 rounded-lg border-gray-300 text-sm">
        <input name="items[${i}][quantity]" type="number" step="0.001" min="0.001" placeholder="${@js(__('الكمية'))}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
        <input name="items[${i}][unit_price]" type="number" step="0.01" min="0" placeholder="${@js(__('سعر الوحدة'))}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
        <button type="button" onclick="this.closest('.item-row').remove()" class="col-span-2 md:col-span-1 text-red-500 text-lg">×</button>`;
    document.getElementById('items').appendChild(row);
    i++;
}
</script>
@endsection

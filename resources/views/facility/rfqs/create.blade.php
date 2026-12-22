@extends('facility.layouts.app')

@section('title', __('طلب عروض أسعار جديد'))

@section('content')
@php $in = 'w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500'; @endphp
<div class="p-4 md:p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('طلب عروض أسعار جديد') }}</h1>

    <form method="POST" action="{{ route('facility.rfqs.store') }}" class="bg-white rounded-lg shadow-sm">
        @csrf
        <div class="p-5 border-b grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>@include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'fields' => [
                    ['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true],
                    ['key' => 'description', 'label' => __('وصف / ملاحظات'), 'type' => 'textarea', 'rows' => 2],
                ],
            ])@error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('المشروع المرتبط') }}</label>
                <select name="product_id" class="{{ $in }}">
                    <option value="">{{ __('— بدون —') }}</option>
                    @foreach($projects as $p)
                    <option value="{{ $p->id }}" @selected(old('product_id', request('product_id')) == $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #') . $p->id }}</option>
                    @endforeach
                </select></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('آخر موعد لاستقبال العروض') }}</label>
                <input type="date" name="due_date" value="{{ old('due_date') }}" class="{{ $in }}"></div>
        </div>
        <div class="p-5 border-b">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold text-gray-700">{{ __('البنود المطلوب تسعيرها') }}</h2>
                <button type="button" onclick="addRfqItem()" class="px-3 py-1.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('+ بند') }}</button>
            </div>
            <div id="rfq-items" class="space-y-3">
                <div class="grid grid-cols-4 md:grid-cols-12 gap-2 item-row">
                    <input name="items[0][description]" placeholder="{{ __('اسم البند') }}" required class="col-span-4 md:col-span-7 rounded-lg border-gray-300 text-sm">
                    <input name="items[0][unit]" placeholder="{{ __('الوحدة') }}" class="col-span-2 rounded-lg border-gray-300 text-sm">
                    <input name="items[0][quantity]" type="number" step="0.001" min="0.001" placeholder="{{ __('الكمية') }}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
                    <button type="button" onclick="this.closest('.item-row').remove()" class="col-span-2 md:col-span-1 text-red-500 text-lg">×</button>
                </div>
            </div>
            @error('items')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
        </div>
        <div class="p-5 flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ الطلب') }}</button>
            <a href="{{ route('facility.rfqs.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
<script>
let rfqRow = 1;
function addRfqItem() {
    const row = document.createElement('div');
    row.className = 'grid grid-cols-4 md:grid-cols-12 gap-2 item-row';
    row.innerHTML = `
        <input name="items[${rfqRow}][description]" placeholder="${@js(__('اسم البند'))}" required class="col-span-4 md:col-span-7 rounded-lg border-gray-300 text-sm">
        <input name="items[${rfqRow}][unit]" placeholder="${@js(__('الوحدة'))}" class="col-span-2 rounded-lg border-gray-300 text-sm">
        <input name="items[${rfqRow}][quantity]" type="number" step="0.001" min="0.001" placeholder="${@js(__('الكمية'))}" required class="col-span-2 rounded-lg border-gray-300 text-sm">
        <button type="button" onclick="this.closest('.item-row').remove()" class="col-span-2 md:col-span-1 text-red-500 text-lg">×</button>`;
    document.getElementById('rfq-items').appendChild(row);
    rfqRow++;
}
</script>
@endsection

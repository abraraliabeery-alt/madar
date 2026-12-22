@extends('facility.layouts.app')

@section('title', __('طلب اعتماد مادة جديد'))

@section('content')
@php $in = 'w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500'; @endphp
<div class="field-screen p-4 md:p-6 max-w-4xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('طلب اعتماد مادة جديد') }}</h1>

    <form method="POST" action="{{ route('facility.submittals.store') }}" enctype="multipart/form-data" class="bg-white rounded-lg shadow-sm">
        @csrf
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('المشروع') }} <span class="text-red-500">*</span></label>
                <select name="product_id" id="ms-project" required class="{{ $in }}">
                    <option value="">{{ __('— اختر —') }}</option>
                    @foreach($projects as $p)
                    <option value="{{ $p->id }}" @selected(old('product_id', request('product_id')) == $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #') . $p->id }}</option>
                    @endforeach
                </select>@error('product_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('بند جدول الكميات') }}</label>
                <select name="boq_item_id" id="ms-boq" class="{{ $in }}" data-old="{{ old('boq_item_id') }}">
                    <option value="">{{ __('— بدون —') }}</option>
                </select>@error('boq_item_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div class="md:col-span-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('المادة'), 'requiredFirst' => true, 'placeholder' => __('مثال: بلاط بورسلان 60×60')], ['key' => 'manufacturer', 'label' => __('المصنع / العلامة')], ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3]], 'items' => \App\Support\Translations::items(null, ['title','manufacturer','description'])])</div>
            
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('المورد') }}</label>
                <select name="supplier_id" class="{{ $in }}">
                    <option value="">{{ __('— بدون —') }}</option>
                    @foreach($suppliers as $s)
                    <option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('بند المواصفات') }}</label>
                <input name="spec_section" value="{{ old('spec_section') }}" maxlength="100" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('موعد الاعتماد المطلوب') }}</label>
                <input type="date" name="due_date" value="{{ old('due_date') }}" class="{{ $in }}"></div>
            
            <div class="md:col-span-2"><label class="block text-sm text-gray-600 mb-1">{{ __('ملاحظة التقديم') }}</label>
                <textarea name="note" rows="2" class="{{ $in }}">{{ old('note') }}</textarea></div>
            <div class="md:col-span-2"><label class="block text-sm text-gray-600 mb-1">{{ __('المرفقات (كتالوج، شهادات، عينات مصورة)') }}</label>
                <input type="file" name="files[]" multiple class="block w-full text-sm">
                @error('files')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                @error('files.*')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
        </div>
        <div class="p-5 border-t flex flex-wrap gap-3">
            <button type="submit" name="submit_now" value="1" class="px-6 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ وتقديم للمراجعة') }}</button>
            <button type="submit" class="px-6 py-2.5 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('حفظ كمسودة') }}</button>
            <a href="{{ route('facility.submittals.index') }}" class="px-6 py-2.5 text-sm text-gray-600">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
<script>
(function () {
    const boq = @json($boqItems);
    const project = document.getElementById('ms-project');
    const select = document.getElementById('ms-boq');
    const none = select.options[0].text;
    function fill() {
        const old = select.dataset.old;
        select.innerHTML = '';
        select.add(new Option(none, ''));
        (boq[project.value] || []).forEach(function (b) {
            const o = new Option(b.label, b.id);
            if (String(b.id) === old) { o.selected = true; }
            select.add(o);
        });
    }
    project.addEventListener('change', function () { select.dataset.old = ''; fill(); });
    fill();
})();
</script>
@endsection

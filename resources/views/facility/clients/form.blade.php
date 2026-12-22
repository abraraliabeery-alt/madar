@extends('facility.layouts.app')

@section('title', $client->exists ? __('تعديل العميل') : __('عميل جديد'))

@php $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500'; @endphp

@section('content')
<div class="p-6 max-w-2xl">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ $client->exists ? __('تعديل العميل') . ' — ' . $client->name : __('عميل جديد') }}</h1>

    @if($errors->any())<div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $client->exists ? route('facility.clients.update', $client) : route('facility.clients.store') }}" class="bg-white rounded-lg shadow-sm p-6 grid grid-cols-1 md:grid-cols-2 gap-5">
        @csrf
        @if($client->exists) @method('PUT') @endif

        <div class="md:col-span-2">
            @include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'fields' => [
                    ['key' => 'name', 'label' => __('اسم العميل'), 'requiredFirst' => true],
                ],
                'items' => $client->exists ? $client->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all() : [],
            ])
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('الجوال') }}</label>
            <input name="phone" value="{{ old('phone', $client->phone) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('البريد الإلكتروني') }}</label>
            <input type="email" name="email" value="{{ old('email', $client->email) }}" maxlength="255" dir="ltr" class="{{ $cls }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('الرقم الضريبي') }}</label>
            <input name="tax_number" value="{{ old('tax_number', $client->tax_number) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('السجل التجاري') }}</label>
            <input name="commercial_register_number" value="{{ old('commercial_register_number', $client->commercial_register_number) }}" maxlength="40" dir="ltr" class="{{ $cls }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('جهة الاتصال') }}</label>
            <input name="contact_person" value="{{ old('contact_person', $client->contact_person) }}" maxlength="255" class="{{ $cls }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('حساب المنصة (اختياري)') }}</label>
            <input name="user_id" value="{{ old('user_id', $client->user_id) }}" placeholder="{{ __('معرف المستخدم إن كان له حساب') }}" dir="ltr" class="{{ $cls }}">
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('العنوان') }}</label>
            <input name="address" value="{{ old('address', $client->address) }}" maxlength="500" class="{{ $cls }}">
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('ملاحظات') }}</label>
            <textarea name="notes" rows="2" maxlength="2000" class="{{ $cls }}">{{ old('notes', $client->notes) }}</textarea>
        </div>

        <div class="md:col-span-2 flex gap-3">
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            <a href="{{ $client->exists ? route('facility.clients.show', $client) : route('facility.clients.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
@endsection

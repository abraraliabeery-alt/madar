@extends('facility.layouts.app')

@section('title', __('سجل الموردين'))

@section('content')
@php
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'procurement.edit');
    $s = $editing;
    $in = 'w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp
<div class="p-4 md:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('سجل الموردين') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('موردو الشركة وبياناتهم الضريبية والبنكية وحجم التعامل معهم') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('facility.rfqs.index') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('طلبات عروض الأسعار') }}</a>
            <a href="{{ route('facility.procurement.index') }}" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('أوامر الشراء') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 text-sm">{{ session('success') }}</div>@endif

    @if($canEdit)
    <form method="POST" action="{{ $s ? route('facility.suppliers.update', $s) : route('facility.suppliers.store') }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
        @csrf
        @if($s) @method('PUT') @endif
        <h2 class="font-bold text-gray-700 mb-4">{{ $s ? __('تعديل المورد') . ': ' . $s->name : __('إضافة مورد') }}</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>@include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'inputClass' => $in,
                'fields' => [['key' => 'name', 'label' => __('اسم المورد'), 'requiredFirst' => true]],
                'items' => $s ? $s->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all() : [],
            ])@error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('التصنيف') }}</label>
                <input name="category" value="{{ old('category', $s?->category) }}" maxlength="100" placeholder="{{ __('خرسانة، حديد، كهرباء...') }}" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('الشخص المسؤول') }}</label>
                <input name="contact_person" value="{{ old('contact_person', $s?->contact_person) }}" maxlength="255" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('الجوال') }}</label>
                <input name="phone" value="{{ old('phone', $s?->phone) }}" maxlength="30" dir="ltr" inputmode="tel" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('البريد الإلكتروني') }}</label>
                <input type="email" name="email" value="{{ old('email', $s?->email) }}" dir="ltr" class="{{ $in }}">@error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('مدة السداد (يوم)') }}</label>
                <input type="number" min="0" max="365" name="payment_terms_days" value="{{ old('payment_terms_days', $s?->payment_terms_days) }}" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('الرقم الضريبي') }}</label>
                <input name="vat_number" value="{{ old('vat_number', $s?->vat_number) }}" dir="ltr" inputmode="numeric" maxlength="15" class="{{ $in }}">@error('vat_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('السجل التجاري') }}</label>
                <input name="cr_number" value="{{ old('cr_number', $s?->cr_number) }}" dir="ltr" maxlength="20" class="{{ $in }}">
                @include('integrations.wathq-verify', ['facilityId' => $facility->id ?? auth()->user()->facilities()->value('facilities.id'), 'cr' => $s?->cr_number])</div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('الآيبان') }}</label>
                <input name="iban" value="{{ old('iban', $s?->iban) }}" dir="ltr" maxlength="34" placeholder="SA..." class="{{ $in }}">@error('iban')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
            <div class="md:col-span-2"><label class="block text-sm text-gray-600 mb-1">{{ __('العنوان') }}</label>
                <input name="address" value="{{ old('address', $s?->address) }}" maxlength="1000" class="{{ $in }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">{{ __('ملاحظات') }}</label>
                <input name="notes" value="{{ old('notes', $s?->notes) }}" maxlength="2000" class="{{ $in }}"></div>
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-4">
            @if($s)
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $s->is_active))> {{ __('نشط') }}</label>
            @endif
            <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ') }}</button>
            @if($s)<a href="{{ route('facility.suppliers.index') }}" class="px-6 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('إلغاء') }}</a>@endif
        </div>
    </form>
    @endif

    <form method="GET" class="flex flex-wrap gap-2 mb-4">
        <input name="search" value="{{ request('search') }}" placeholder="{{ __('بحث بالاسم أو التصنيف أو الجوال') }}" class="rounded-lg border-gray-300 text-sm flex-1 min-w-[12rem]">
        <select name="status" class="rounded-lg border-gray-300 text-sm">
            <option value="">{{ __('النشطون') }}</option>
            <option value="inactive" @selected(request('status') === 'inactive')>{{ __('الموقوفون') }}</option>
        </select>
        <button class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm">{{ __('بحث') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('المورد') }}</th>
                    <th class="px-4 py-3">{{ __('التصنيف') }}</th>
                    <th class="px-4 py-3">{{ __('الجوال') }}</th>
                    <th class="px-4 py-3">{{ __('الرقم الضريبي') }}</th>
                    <th class="px-4 py-3">{{ __('أوامر الشراء') }}</th>
                    <th class="px-4 py-3">{{ __('إجمالي المشتريات') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($suppliers as $row)
                <tr>
                    <td class="px-4 py-3 font-semibold">{{ $row->name }}@if($row->contact_person)<div class="text-xs text-gray-500">{{ $row->contact_person }}</div>@endif</td>
                    <td class="px-4 py-3">{{ $row->category ?: '—' }}</td>
                    <td class="px-4 py-3" dir="ltr">{{ $row->phone ?: '—' }}</td>
                    <td class="px-4 py-3" dir="ltr">{{ $row->vat_number ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $row->purchase_orders_count }}</td>
                    <td class="px-4 py-3">{{ number_format((float) $row->purchased_total, 2) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($canEdit)
                        <a href="{{ route('facility.suppliers.index', ['edit' => $row->id]) }}" class="text-indigo-600 hover:underline">{{ __('تعديل') }}</a>
                        <a href="{{ route('facility.procurement.create', ['supplier_id' => $row->id]) }}" class="text-indigo-600 hover:underline ms-3">{{ __('أمر شراء') }}</a>
                        <form method="POST" action="{{ route('facility.suppliers.destroy', $row) }}" class="inline ms-3" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المورد؟')) }})">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline">{{ __('حذف') }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">{{ __('لا يوجد موردون بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $suppliers->links() }}</div>
</div>
@endsection

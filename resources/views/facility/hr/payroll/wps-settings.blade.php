@extends('facility.layouts.app')

@section('title', __('إعدادات حماية الأجور'))

@section('content')
<div class="container mx-auto px-4 py-6 max-w-3xl">
    <a href="{{ route('facility.hr.payroll.index') }}" class="text-sm text-indigo-600">← {{ __('مسيرات الرواتب') }}</a>
    <h1 class="text-2xl font-bold mt-1 mb-2">{{ __('إعدادات حماية الأجور') }}</h1>
    <p class="text-sm text-gray-500 mb-6">{{ __('بيانات منشأتك التي تظهر في ملف الرواتب الذي ترفعه على منصة مدد أو بنكك. لا يرسل النظام شيئا لأي جهة.') }}</p>

    <form method="POST" action="{{ route('facility.hr.payroll.wps-settings.update') }}" class="bg-white rounded-lg shadow-sm p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
        @csrf
        <div><label class="block text-sm text-gray-600 mb-1">{{ __('رقم المنشأة في الموارد البشرية') }} <span class="text-red-500">*</span></label>
            <input name="mol_establishment_number" value="{{ old('mol_establishment_number', $settings->mol_establishment_number) }}" required dir="ltr" placeholder="1-1234567" class="w-full rounded-lg border-gray-300 text-sm">
            @error('mol_establishment_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
        <div><label class="block text-sm text-gray-600 mb-1">{{ __('رقم المنشأة في مدد (إن اختلف)') }}</label>
            <input name="mudad_establishment_id" value="{{ old('mudad_establishment_id', $settings->mudad_establishment_id) }}" dir="ltr" class="w-full rounded-lg border-gray-300 text-sm"></div>
        <div><label class="block text-sm text-gray-600 mb-1">{{ __('السجل التجاري') }}</label>
            <input name="cr_number" value="{{ old('cr_number', $settings->cr_number) }}" dir="ltr" maxlength="10" class="w-full rounded-lg border-gray-300 text-sm">
            @error('cr_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
        <div><label class="block text-sm text-gray-600 mb-1">{{ __('البنك المصروف منه') }}</label>
            <input name="bank_name" value="{{ old('bank_name', $settings->bank_name) }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
        <div class="md:col-span-2"><label class="block text-sm text-gray-600 mb-1">{{ __('آيبان حساب الشركة') }} <span class="text-red-500">*</span></label>
            <input name="iban" value="{{ old('iban', $settings->iban) }}" required dir="ltr" placeholder="SA0000000000000000000000" class="w-full rounded-lg border-gray-300 text-sm">
            @error('iban')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror</div>
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'payroll.edit'))
        <div class="md:col-span-2"><button class="px-6 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('حفظ') }}</button></div>
        @endif
    </form>
</div>
@endsection

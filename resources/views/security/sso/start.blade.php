@extends('layouts.app')

@section('title', __('الدخول بحساب الشركة'))

@section('content')
<div class="min-h-screen bg-gray-50 py-12 px-4">
    <div class="max-w-md mx-auto bg-white rounded-xl shadow p-8">
        <div class="text-center mb-6">
            <i class="fas fa-building-shield text-4xl text-primary-600 mb-3"></i>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('الدخول بحساب الشركة') }}</h1>
            <p class="text-gray-600 mt-2 text-sm">{{ __('لشركات مفعل لديها الدخول الموحد (Microsoft أو Google). أدخل بريد العمل وسننقلك لصفحة دخول شركتك.') }}</p>
        </div>
        <form method="POST" action="{{ route('sso.begin') }}" class="space-y-4">
            @csrf
            <input type="email" name="email" value="{{ old('email') }}" required autofocus dir="ltr" autocomplete="email"
                   class="w-full border rounded-lg px-3 py-3 @error('email') border-red-500 @enderror" placeholder="name@company.com">
            @error('email')<p class="text-red-600 text-sm">{{ $message }}</p>@enderror
            <button class="w-full bg-primary-600 hover:bg-primary-700 text-white rounded-lg py-3 font-medium">{{ __('متابعة') }}</button>
        </form>
        <a href="{{ route('phone.otp.login.form') }}" class="block text-center text-sm text-gray-500 mt-4">{{ __('الدخول برقم الجوال') }}</a>
    </div>
</div>
@endsection

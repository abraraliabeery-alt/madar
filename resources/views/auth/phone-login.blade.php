@extends('layouts.app')

@section('title', __('auth.login.title'))

@section('content')
<div class="min-h-screen bg-gradient-to-br from-blue-50 to-indigo-100 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md mx-auto">
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-gradient-to-br from-primary-500 to-primary-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-mobile-screen text-white text-3xl"></i>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">{{ !$signUpOpen ? __('auth.login.title') : ($wantsFacility ? __('سجل منشأتك') : __('الدخول أو إنشاء حساب')) }}</h1>
            <p class="text-gray-600 mt-2">{{ __('أدخل رقم الجوال وكلمة المرور') }}</p>
        </div>

        <div class="bg-white rounded-2xl shadow-xl p-6 sm:p-8">
            @if(session('notice'))
                <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 px-4 py-3 text-sm" role="status">{{ session('notice') }}</div>
            @endif

            <form method="POST" action="{{ route('phone.otp.login.send') }}">
                @csrf

                <div class="mb-6">
                    <label for="phone_number" class="block text-sm font-medium text-gray-700 mb-2">{{ __('رقم الجوال') }}</label>
                    <input id="phone_number" type="tel" name="phone_number" value="{{ old('phone_number') }}" required autocomplete="tel" autofocus
                           class="w-full px-4 py-3 border border-gray-300 rounded-lg text-start focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-colors @error('phone_number') border-red-500 @enderror"
                           placeholder="05xxxxxxxx">
                    @error('phone_number')<p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                </div>

                <x-password-field :label="__('كلمة المرور')">
                    <a href="{{ route('password.forgot') }}" class="text-sm text-primary-700 underline">{{ __('auth.login.forgot_password') }}</a>
                </x-password-field>

                <button type="submit" class="w-full bg-primary-600 hover:bg-primary-700 text-white py-3 rounded-lg font-medium text-lg transition-colors">
                    {{ $signUpOpen ? __('متابعة') : __('auth.login.login_button') }}
                </button>

                @if($otpEnabled ?? false)
                    <div class="my-4 text-center text-sm text-gray-500">{{ __('auth.login.or') }}</div>
                    <button type="submit" formaction="{{ route('phone.otp.request') }}" formnovalidate class="w-full border border-primary-500 text-primary-600 py-3 rounded-lg font-medium text-lg hover:bg-primary-50 transition-colors">
                        <i class="fas fa-mobile-screen me-2"></i>{{ __('الدخول برمز الجوال') }}
                    </button>
                    <p class="mt-2 text-center text-sm text-gray-500">{{ __('اكتب رقم جوالك فقط، ويصلك رمز التحقق') }}</p>
                @endif
            </form>

            @if($signUpOpen)
                <p class="mt-6 text-center text-sm text-gray-600">{{ __('ما عندك حساب؟ اكتب رقمك واختر كلمة مرور، وننشئ حسابك في الخطوة التالية.') }}</p>
            @endif
        </div>

        <div class="text-center mt-6">
            <a href="{{ route('home') }}" class="text-gray-600 hover:text-gray-900 font-medium">{{ __('auth.register.back_to_home') }}</a>
        </div>
    </div>
</div>
@endsection

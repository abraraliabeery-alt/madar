@extends('layouts.app')

@section('title', __('auth.passwords.email.title'))

@section('content')
<div class="min-h-screen bg-gradient-to-br from-blue-50 to-indigo-100 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md mx-auto">
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-gradient-to-br from-primary-500 to-primary-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-key text-white text-3xl"></i>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">{{ __('auth.login.forgot_password') }}</h1>
            <p class="text-gray-600 mt-2">{{ $otpEnabled ? __('نرسل لك رمزا على جوالك، ثم تختار كلمة مرور جديدة') : __('نتأكد أولا أن الرقم لك، ثم نعيد لك الدخول') }}</p>
        </div>

        <div class="bg-white rounded-2xl shadow-xl p-6 sm:p-8">
            @if(session('notice'))
                <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 px-4 py-3 text-sm" role="status">{{ session('notice') }}</div>
            @endif

            @if($otpEnabled)
                <form method="POST" action="{{ route('phone.otp.request') }}">
                    @csrf
                    <input type="hidden" name="reset" value="1">

                <div class="mb-6">
                    <label for="phone_number" class="block text-sm font-medium text-gray-700 mb-2">{{ __('رقم الجوال') }}</label>
                    <input id="phone_number" type="tel" name="phone_number" value="{{ old('phone_number') }}" required autocomplete="tel" autofocus
                           class="w-full px-4 py-3 border border-gray-300 rounded-lg text-start focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-colors @error('phone_number') border-red-500 @enderror"
                           placeholder="05xxxxxxxx">
                    @error('phone_number')<p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                </div>

                    <button type="submit" class="w-full bg-primary-600 hover:bg-primary-700 text-white py-3 rounded-lg font-medium text-lg transition-colors">{{ __('أرسل الرمز') }}</button>
                </form>
            @elseif(\App\Support\Dedicated\DedicatedInstance::facilityId() === null)
                <p class="text-gray-700 mb-6">{{ __('راسلنا من صفحة التواصل، واكتب رقم الجوال المسجل واسم منشأتك إن وجدت، ونتواصل معك لاستعادة حسابك.') }}</p>
                <a href="{{ route('public.contact') }}" class="block text-center w-full bg-primary-600 hover:bg-primary-700 text-white py-3 rounded-lg font-medium text-lg transition-colors">{{ __('تواصل معنا') }}</a>
            @else
                <p class="text-gray-700">{{ __('اطلب من مدير النظام في منشأتك تعيين كلمة مرور جديدة لك.') }}</p>
            @endif

            <p class="mt-6 text-center">
                <a href="{{ route('login') }}" class="text-primary-700 font-medium underline">{{ __('auth.passwords.email.back_to_login') }}</a>
            </p>
        </div>

        <div class="text-center mt-6">
            <a href="{{ route('home') }}" class="text-gray-600 hover:text-gray-900 font-medium">{{ __('auth.register.back_to_home') }}</a>
        </div>
    </div>
</div>
@endsection

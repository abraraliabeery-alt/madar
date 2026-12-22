@extends('layouts.app')

@section('title', __('تفعيل التحقق الثنائي'))

@section('content')
<div class="min-h-screen bg-gray-50 py-10 px-4">
    <div class="max-w-xl mx-auto bg-white rounded-xl shadow p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-2">{{ __('تفعيل التحقق الثنائي') }}</h1>
        @if(session('error'))<div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-3 mb-4">{{ session('error') }}</div>@endif
        @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 mb-4">{{ session('success') }}</div>@endif
        <p class="text-gray-600 text-sm mb-6">{{ __('يحمي حسابك حتى لو عرفت كلمة المرور: عند الدخول نطلب رمزا متغيرا من تطبيق في جوالك (Google Authenticator أو Microsoft Authenticator أو Authy).') }}</p>
        <ol class="space-y-6 text-sm text-gray-800">
            <li>
                <p class="font-semibold mb-2">1. {{ __('امسح الرمز بتطبيق المصادقة') }}</p>
                <div class="flex justify-center bg-white p-2 border rounded-lg w-fit mx-auto">{!! $qr !!}</div>
                <p class="text-xs text-gray-500 mt-2 text-center">{{ __('أو أدخل المفتاح يدويا:') }} <code dir="ltr" class="bg-gray-100 px-2 py-1 rounded select-all">{{ $secret }}</code></p>
            </li>
            <li>
                <p class="font-semibold mb-2">2. {{ __('أدخل الرمز الظاهر في التطبيق للتأكيد') }}</p>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="flex gap-2">
                    @csrf
                    <input name="code" inputmode="numeric" autocomplete="one-time-code" required dir="ltr" class="flex-1 text-center tracking-widest border rounded-lg px-3 py-2" placeholder="123 456">
                    <button class="bg-primary-600 hover:bg-primary-700 text-white rounded-lg px-5">{{ __('تفعيل') }}</button>
                </form>
                @error('code')<p class="text-red-600 text-sm mt-1">{{ $message }}</p>@enderror
            </li>
        </ol>
        @unless($required)
            <a href="{{ url()->previous() }}" class="block text-center text-sm text-gray-500 mt-6">{{ __('لاحقا') }}</a>
        @endunless
    </div>
</div>
@endsection

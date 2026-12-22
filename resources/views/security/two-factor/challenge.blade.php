@extends('layouts.app')

@section('title', __('التحقق الثنائي'))

@section('content')
<div class="min-h-screen bg-gray-50 py-12 px-4">
    <div class="max-w-md mx-auto bg-white rounded-xl shadow p-8">
        <div class="text-center mb-6">
            <i class="fas fa-shield-halved text-4xl text-primary-600 mb-3"></i>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('التحقق الثنائي') }}</h1>
            <p class="text-gray-600 mt-2 text-sm">{{ __('أدخل الرمز المكون من 6 أرقام من تطبيق المصادقة في جوالك، أو أحد رموز الاسترداد.') }}</p>
        </div>
        <form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-4">
            @csrf
            <input name="code" inputmode="numeric" autocomplete="one-time-code" autofocus required dir="ltr"
                   class="w-full text-center tracking-widest text-xl border rounded-lg px-3 py-3 @error('code') border-red-500 @enderror" placeholder="123 456">
            @error('code')<p class="text-red-600 text-sm">{{ $message }}</p>@enderror
            <button class="w-full bg-primary-600 hover:bg-primary-700 text-white rounded-lg py-3 font-medium">{{ __('تحقق') }}</button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="text-center mt-4">@csrf
            <button class="text-sm text-gray-500 hover:text-gray-800">{{ __('تسجيل الخروج') }}</button>
        </form>
    </div>
</div>
@endsection

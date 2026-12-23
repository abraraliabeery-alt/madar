@extends('layouts.app')

@section('title', __('اختر نوع حسابك'))

@section('content')
<div class="min-h-screen bg-gradient-to-br from-blue-50 to-indigo-100 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md mx-auto">
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-gradient-to-br from-primary-500 to-primary-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-user-plus text-white text-3xl"></i>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">{{ __('اختر نوع حسابك') }}</h1>
            <p class="text-gray-600 mt-2">{{ __('ما لقينا حسابًا بهذا الرقم. اختر نوع الحساب وننشئه لك.') }}</p>
        </div>

        <div class="bg-white rounded-2xl shadow-xl p-6 sm:p-8">
            @if(session('notice'))
                <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 px-4 py-3 text-sm" role="status">{{ session('notice') }}</div>
            @endif

            <div class="mb-6 flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-4 py-3">
                <span class="font-bold" dir="ltr">{{ $phone }}</span>
                <form method="POST" action="{{ route('register.cancel') }}">
                    @csrf
                    <button type="submit" class="text-sm text-primary-700 underline">{{ __('تغيير الرقم') }}</button>
                </form>
            </div>

            <form method="POST" action="{{ route('register.type') }}">
                @csrf

                <x-account-type :selected="old('login_intent', $type)" required />

                <button type="submit" class="w-full bg-primary-600 hover:bg-primary-700 text-white py-3 rounded-lg font-medium text-lg transition-colors">
                    {{ __('auth.register.create_account_button') }}
                </button>

                <p class="mt-4 text-center text-xs text-gray-600">
                    {{ __('بإنشاء الحساب فأنت توافق على') }}
                    <a href="{{ route('public.terms') }}" target="_blank" rel="noopener" class="underline">{{ __('auth.register.terms_conditions') }}</a>
                    {{ __('و') }}
                    <a href="{{ route('public.privacy') }}" target="_blank" rel="noopener" class="underline">{{ __('auth.register.privacy_policy') }}</a>
                </p>
            </form>
        </div>
    </div>
</div>
@endsection

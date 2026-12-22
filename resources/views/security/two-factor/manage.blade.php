@extends('layouts.app')

@section('title', __('التحقق الثنائي'))

@section('content')
<div class="min-h-screen bg-gray-50 py-10 px-4">
    <div class="max-w-xl mx-auto bg-white rounded-xl shadow p-8 space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('التحقق الثنائي') }} <span class="text-sm bg-green-100 text-green-800 rounded px-2 py-1 align-middle">{{ __('مفعل') }}</span></h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('منذ') }} {{ $since?->format('Y-m-d') }} · {{ __('رموز الاسترداد المتبقية: :n', ['n' => $remaining]) }}</p>
        </div>
        @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ session('error') }}</div>@endif
        @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3">{{ session('success') }}</div>@endif
        @error('code')<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ $message }}</div>@enderror

        <form method="POST" action="{{ route('two-factor.regenerate') }}" class="border rounded-lg p-4 space-y-2">
            @csrf
            <p class="font-semibold">{{ __('رموز استرداد جديدة') }}</p>
            <p class="text-sm text-gray-600">{{ __('تلغى الرموز السابقة. أدخل رمزا من التطبيق للتأكيد.') }}</p>
            <div class="flex gap-2"><input name="code" required dir="ltr" class="flex-1 border rounded-lg px-3 py-2 text-center" placeholder="123 456">
            <button class="bg-gray-800 text-white rounded-lg px-4">{{ __('إنشاء') }}</button></div>
        </form>

        @if($required)
            <p class="text-sm text-gray-500">{{ __('شركتك تشترط التحقق الثنائي، لذلك لا يمكن إيقافه.') }}</p>
        @else
            <form method="POST" action="{{ route('two-factor.disable') }}" class="border border-red-200 rounded-lg p-4 space-y-2">
                @csrf
                <p class="font-semibold text-red-700">{{ __('إيقاف التحقق الثنائي') }}</p>
                <div class="flex gap-2"><input name="code" required dir="ltr" class="flex-1 border rounded-lg px-3 py-2 text-center" placeholder="{{ __('رمز التطبيق أو رمز استرداد') }}">
                <button class="bg-red-600 text-white rounded-lg px-4">{{ __('إيقاف') }}</button></div>
            </form>
        @endif
    </div>
</div>
@endsection

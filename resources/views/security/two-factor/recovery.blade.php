@extends('layouts.app')

@section('title', __('رموز الاسترداد'))

@section('content')
<div class="min-h-screen bg-gray-50 py-10 px-4">
    <div class="max-w-xl mx-auto bg-white rounded-xl shadow p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-2">{{ __('احفظ رموز الاسترداد') }}</h1>
        <p class="text-sm text-gray-600 mb-4">{{ __('إذا فقدت جوالك استخدم أحد هذه الرموز بدل رمز التطبيق. كل رمز يعمل مرة واحدة، ولن تظهر مرة أخرى.') }}</p>
        <div class="grid grid-cols-2 gap-2 bg-gray-50 border rounded-lg p-4 font-mono text-center" dir="ltr" id="codes">
            @foreach($codes as $c)<span class="select-all">{{ $c }}</span>@endforeach
        </div>
        <div class="flex gap-2 mt-4">
            <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('codes').innerText)" class="flex-1 border rounded-lg py-2">{{ __('نسخ') }}</button>
            <a href="{{ auth()->user()->facilities()->exists() ? route('facility.dashboard') : url('/') }}" class="flex-1 text-center bg-primary-600 text-white rounded-lg py-2">{{ __('حفظتها، متابعة') }}</a>
        </div>
    </div>
</div>
@endsection

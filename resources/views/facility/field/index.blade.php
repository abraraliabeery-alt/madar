@extends('facility.layouts.app')

@section('title', __('الميدان'))

@section('content')
@php $pt = fn ($p) => ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #') . $p->id; @endphp
<div class="field-screen px-3 py-4 md:p-6 max-w-3xl mx-auto">
    <h1 class="text-xl md:text-2xl font-bold text-gray-800 mb-1">{{ __('الميدان') }}</h1>
    <p class="text-sm text-gray-500 mb-4">{{ __('كل ما يحتاجه فريق الموقع من الجوال بلمسة واحدة') }}</p>

    @if($projects->isNotEmpty())
    <form method="GET" action="{{ route('facility.field') }}" class="mb-5">
        <label class="block text-sm text-gray-600 mb-1">{{ __('المشروع') }}</label>
        <select name="project" onchange="this.form.submit()" class="w-full rounded-xl border-gray-300 text-base">
            <option value="">{{ __('— اختر المشروع —') }}</option>
            @foreach($projects as $p)
            <option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $pt($p) }}</option>
            @endforeach
        </select>
        <noscript><button class="mt-2 px-4 py-2 bg-gray-800 text-white rounded-lg">{{ __('عرض') }}</button></noscript>
    </form>
    @endif

    @if($projectTiles)
    <h2 class="text-sm font-semibold text-gray-600 mb-2">{{ $pt($project) }}</h2>
    <div class="grid grid-cols-2 gap-3 mb-6">
        @foreach($projectTiles as $t)
        <a href="{{ $t['url'] }}" class="field-tile {{ $t['color'] }}"><i class="fas {{ $t['icon'] }} text-2xl"></i><span>{{ $t['label'] }}</span></a>
        @endforeach
    </div>
    @elseif($projects->isNotEmpty())
    <p class="text-sm text-gray-500 mb-6">{{ __('اختر المشروع لتظهر أعمال الموقع الخاصة به') }}</p>
    @endif

    <div class="grid grid-cols-2 gap-3">
        @foreach($generalTiles as $t)
        <a href="{{ $t['url'] }}" class="field-tile {{ $t['color'] }}"><i class="fas {{ $t['icon'] }} text-2xl"></i><span>{{ $t['label'] }}</span></a>
        @endforeach
    </div>
</div>
@endsection

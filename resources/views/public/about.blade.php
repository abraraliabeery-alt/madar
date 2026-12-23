@extends('layouts.app')

@section('title', __('general.about.title'))

@section('content')
<div class="min-h-screen bg-gray-50">
    <!-- Hero Section -->
    <div class="bg-gradient-to-r from-primary-600 to-primary-800 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
            <div class="text-center">
                <h1 class="text-4xl md:text-5xl font-bold mb-6">{{ __('general.about.title') }}</h1>
                <p class="text-xl text-primary-100 max-w-3xl mx-auto">
                    {{ __('general.about.subtitle') }}
                </p>
            </div>
        </div>
    </div>

    <!-- About Content -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
            <div>
                <h2 class="text-3xl font-bold text-gray-900 mb-6">{{ __('general.about.story') }}</h2>
                <p class="text-lg text-gray-600 mb-6 leading-relaxed">
                    {{ __('general.about.story_desc_1') }}
                </p>
                <p class="text-lg text-gray-600 mb-6 leading-relaxed">
                    {{ __('general.about.story_desc_2') }}
                </p>
                <div class="grid grid-cols-2 gap-4 mt-8">
                    @foreach([
                        ['4', __('أنواع شركات تخدمها المنصة')],
                        ['4', __('لغات: عربي، إنجليزي، أردو، صيني')],
                        ['1', __('إدخال واحد لكل عملية بلا تكرار')],
                        ['QR', __('فاتورة ضريبية متوافقة')],
                    ] as [$factValue, $factLabel])
                        <div class="rounded-xl border border-gray-200 bg-white p-4 text-center">
                            <div class="text-3xl font-extrabold text-primary-600 mb-1">{{ $factValue }}</div>
                            <div class="text-sm text-gray-600">{{ $factLabel }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="relative">
                <img src="{{ asset('images/marketing/dashboard.jpg') }}"
                     alt="{{ __('لوحة تحكم المنشأة في مدار التفاوض') }}" class="rounded-2xl shadow-xl border border-gray-200" loading="lazy">
            </div>
        </div>
    </div>

    <!-- Mission & Vision -->
    <div class="bg-white py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-12">
                <div class="text-center">
                    <div class="bg-primary-100 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-6">
                        <i class="fas fa-bullseye text-2xl text-primary-600"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-900 mb-4">{{ __('general.about.vision') }}</h3>
                    <p class="text-gray-600 leading-relaxed">
                        {{ __('general.about.vision_desc') }}
                    </p>
                </div>
                <div class="text-center">
                    <div class="bg-primary-100 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-6">
                        <i class="fas fa-flag text-2xl text-primary-600"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-900 mb-4">{{ __('general.about.mission') }}</h3>
                    <p class="text-gray-600 leading-relaxed">
                        {{ __('general.about.mission_desc') }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Values -->
    <div class="bg-gray-50 py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl font-bold text-gray-900 mb-4">{{ __('general.about.values') }}</h2>
                <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                    {{ __('general.about.values_subtitle') }}
                </p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <div class="bg-primary-100 w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-handshake text-xl text-primary-600"></i>
                    </div>
                    <h3 class="text-xl font-semibold text-gray-900 mb-3">{{ __('general.about.trust') }}</h3>
                    <p class="text-gray-600">
                        {{ __('general.about.trust_desc') }}
                    </p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <div class="bg-primary-100 w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-star text-xl text-primary-600"></i>
                    </div>
                    <h3 class="text-xl font-semibold text-gray-900 mb-3">{{ __('general.about.excellence') }}</h3>
                    <p class="text-gray-600">
                        {{ __('general.about.excellence_desc') }}
                    </p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <div class="bg-primary-100 w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-lightbulb text-xl text-primary-600"></i>
                    </div>
                    <h3 class="text-xl font-semibold text-gray-900 mb-3">{{ __('general.about.innovation') }}</h3>
                    <p class="text-gray-600">
                        {{ __('general.about.innovation_desc') }}
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- CTA -->
    <div class="bg-primary-600 text-white py-14">
        <div class="max-w-4xl mx-auto px-4 text-center">
            <h2 class="text-2xl sm:text-3xl font-bold">{{ __('شاهد كيف تعمل المنصة مع شركتك') }}</h2>
            <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-center">
                @if(\Illuminate\Support\Facades\Route::has('public.platform'))
                    <a href="{{ route('public.platform') }}" class="inline-flex items-center justify-center rounded-xl bg-white text-primary-700 px-6 py-3 font-bold">{{ __('مدار للشركات') }}</a>
                @endif
                <a href="{{ route('public.contact') }}" class="inline-flex items-center justify-center rounded-xl border border-white/40 text-white px-6 py-3 font-semibold hover:bg-white/10">{{ __('تواصل معنا') }}</a>
            </div>
        </div>
    </div>
</div>
@endsection

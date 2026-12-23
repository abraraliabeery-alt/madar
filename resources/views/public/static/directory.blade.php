@extends('layouts.app')

@php($isFactory = $type === 'factory')
@php($pageTitle = $isFactory ? __('layout.navigation.factories') : __('layout.navigation.suppliers'))

@section('title', $pageTitle)

@section('content')
<section class="text-white" style="background: radial-gradient(900px 380px at 85% -10%, color-mix(in srgb, color-mix(in srgb, var(--brand-brown) 60%, #fff) 35%, transparent), transparent 60%), linear-gradient(160deg,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 60%, #000) 0%,var(--brand-solid, var(--brand-brown)) 60%,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 75%, #000) 100%);">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <div class="flex items-center gap-3">
            <span class="w-12 h-12 rounded-xl bg-white/15 flex items-center justify-center"><i class="fas {{ $isFactory ? 'fa-industry' : 'fa-truck-ramp-box' }} text-xl"></i></span>
            <h1 class="text-3xl sm:text-4xl font-extrabold">{{ $pageTitle }}</h1>
        </div>
        <p class="mt-3 text-white/85 max-w-2xl">
            {{ $isFactory
                ? __('مصانع مسجلة في المنصة تستقبل طلبات العينات وأوامر العمل والتوريد.')
                : __('موردون مسجلون في المنصة يستقبلون طلبات عروض الأسعار وأوامر الشراء.') }}
        </p>

        <form method="GET" class="mt-6 grid grid-cols-1 sm:grid-cols-[1fr_220px_auto] gap-3 max-w-3xl">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ $isFactory ? __('ابحث باسم المصنع أو التخصص') : __('ابحث باسم المورد أو المنتج') }}"
                   class="w-full rounded-xl border-0 px-4 py-3 text-slate-900 focus:ring-2 focus:ring-emerald-300">
            <select name="city_id" class="w-full rounded-xl border-0 px-4 py-3 text-slate-900">
                <option value="">{{ __('كل المدن') }}</option>
                @foreach($cities as $city)
                    <option value="{{ $city->id }}" @selected((int) request('city_id') === $city->id)>{{ $city->localized_name ?: $city->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-xl bg-white text-primary-700 font-bold px-6 py-3 hover:bg-emerald-50 transition">
                <i class="fas fa-search"></i> {{ __('بحث') }}
            </button>
        </form>
    </div>
</section>

<section class="bg-slate-50 dark:bg-slate-950 py-10 min-h-[40vh]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">{{ __('النتائج') }}: {{ $facilities->total() }}</p>

        @if($facilities->count())
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($facilities as $facility)
                    <a href="{{ route('public.facilities.show', $facility) }}" class="group block rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 hover:shadow-lg hover:-translate-y-0.5 transition">
                        <div class="flex items-center gap-4">
                            <img src="{{ $facility->logo_url }}" alt="{{ $facility->trName() }}" class="w-14 h-14 rounded-xl object-contain bg-slate-50 border border-slate-100" loading="lazy">
                            <div class="min-w-0">
                                <h2 class="font-bold text-slate-900 dark:text-white truncate">{{ $facility->trName() }}</h2>
                                <div class="text-xs text-slate-500 dark:text-slate-400 truncate">
                                    {{ $facility->facilityCategory?->name }}
                                    @if($facility->city) · {{ $facility->city->localized_name ?: $facility->city->name }} @endif
                                </div>
                            </div>
                        </div>
                        @if($facility->description)
                            <p class="mt-4 text-sm text-slate-600 dark:text-slate-300 line-clamp-2">{{ \Illuminate\Support\Str::limit(strip_tags($facility->description), 140) }}</p>
                        @endif
                        <div class="mt-4 flex items-center justify-between text-sm">
                            @if((float) $facility->rating > 0)
                                <span class="text-amber-500"><i class="fas fa-star"></i> {{ number_format((float) $facility->rating, 1) }}</span>
                            @else
                                <span></span>
                            @endif
                            <span class="font-semibold text-primary-600 dark:text-primary-600">{{ __('عرض الصفحة') }} <i class="fas fa-arrow-left text-xs"></i></span>
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="mt-8">{{ $facilities->links() }}</div>
        @else
            <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-10 text-center">
                <i class="fas {{ $isFactory ? 'fa-industry' : 'fa-truck-ramp-box' }} text-3xl text-slate-300"></i>
                <p class="mt-4 text-slate-700 dark:text-slate-200 font-semibold">
                    {{ request()->hasAny(['q', 'city_id']) ? __('لا توجد نتائج مطابقة لبحثك.') : ($isFactory ? __('لا توجد مصانع مسجلة بعد.') : __('لا يوجد موردون مسجلون بعد.')) }}
                </p>
            </div>
        @endif

        <div class="mt-12 rounded-2xl bg-primary-600 text-white p-6 sm:p-8 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">{{ $isFactory ? __('تملك مصنعا؟') : __('أنت مورد؟') }}</h2>
                <p class="text-white/85 mt-1">{{ __('سجل منشأتك لتظهر هنا وتستقبل الطلبات مباشرة في لوحتك.') }}</p>
            </div>
            @if(\Illuminate\Support\Facades\Route::has('facility.onboarding.create'))
                <a href="{{ route('facility.onboarding.create') }}" class="shrink-0 rounded-xl bg-white text-primary-700 font-bold px-6 py-3">{{ __('سجل منشأتك') }}</a>
            @endif
        </div>
    </div>
</section>
@endsection

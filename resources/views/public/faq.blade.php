@extends('layouts.app')

@section('title', __('public.faq'))

@section('content')
<section class="bg-slate-50 dark:bg-slate-950 py-14">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <h1 class="text-center text-3xl font-extrabold text-slate-900 dark:text-white">{{ __('public.faq') }}</h1>
        <p class="mt-3 text-center text-slate-600 dark:text-slate-300">{{ __('لم تجد إجابتك؟ تواصل معنا ونرد عليك.') }}</p>

        <div class="mt-10 space-y-3">
            @foreach($faqs as $i => $faq)
                <details class="group rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5" {{ $i === 0 ? 'open' : '' }}>
                    <summary class="flex items-center justify-between gap-4 cursor-pointer font-semibold text-slate-900 dark:text-white list-none">
                        <span>{{ $faq['question'] }}</span>
                        <i class="fas fa-chevron-down text-sm transition group-open:rotate-180"></i>
                    </summary>
                    <p class="mt-3 text-slate-600 dark:text-slate-300 leading-relaxed">{{ $faq['answer'] }}</p>
                </details>
            @endforeach
        </div>

        <div class="mt-12 rounded-2xl bg-primary-600 text-white p-6 sm:p-8 text-center">
            <h2 class="text-xl font-bold">{{ __('تدير شركة وتريد أن تعرف هل تناسبك المنصة؟') }}</h2>
            <div class="mt-5 flex flex-col sm:flex-row gap-3 justify-center">
                @if(\Illuminate\Support\Facades\Route::has('public.platform'))
                    <a href="{{ route('public.platform') }}" class="inline-flex items-center justify-center rounded-xl bg-white text-primary-700 px-6 py-3 font-bold">{{ __('مدار للشركات') }}</a>
                @endif
                <a href="{{ route('public.contact') }}" class="inline-flex items-center justify-center rounded-xl border border-white/40 text-white px-6 py-3 font-semibold hover:bg-white/10">{{ __('اتصل بنا') }}</a>
            </div>
        </div>
    </div>
</section>
@endsection

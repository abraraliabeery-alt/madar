@extends('layouts.app')

@section('title', __('الباقات والأسعار — مدار التفاوض'))

@section('meta')
<meta name="description" content="{{ __('اشتراك مدار التفاوض يبنى على نشاط شركتك وعدد مستخدميها. اطلب عرض سعر يناسبك.') }}">
@endsection

@section('content')
@php($registerUrl = \Illuminate\Support\Facades\Route::has('facility.onboarding.create') ? route('facility.onboarding.create') : route('register'))
@php($quoteUrl = \Illuminate\Support\Facades\Route::has('public.contact.quote') ? route('public.contact.quote') : route('public.contact'))

<section class="text-white" style="background: radial-gradient(1000px 420px at 85% -10%, color-mix(in srgb, color-mix(in srgb, var(--brand-brown) 60%, #fff) 35%, transparent), transparent 60%), linear-gradient(160deg,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 60%, #000) 0%,var(--brand-solid, var(--brand-brown)) 60%,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 75%, #000) 100%);">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
        <h1 class="text-3xl sm:text-4xl font-extrabold">{{ __('ادفع مقابل ما تحتاجه شركتك فقط') }}</h1>
        <p class="mt-4 text-lg text-white/85">{{ __('السعر يبنى على نشاط شركتك وعدد مستخدميها، وليس على باقة جاهزة فيها أقسام لن تستخدمها.') }}</p>
        <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
            <a href="{{ $quoteUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white text-primary-700 px-7 py-3.5 font-bold hover:bg-emerald-50 transition">
                <i class="fas fa-file-signature"></i>{{ __('اطلب عرض سعر') }}
            </a>
            <a href="{{ $registerUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/40 text-white px-7 py-3.5 font-semibold hover:bg-white/10 transition">
                <i class="fas fa-building"></i>{{ __('سجل منشأتك وجرب') }}
            </a>
        </div>
    </div>
</section>

<section class="py-16 bg-white dark:bg-black">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-center text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('كيف نحدد سعر اشتراكك') }}</h2>
        <div class="mt-10 grid md:grid-cols-3 gap-6">
            @foreach([
                ['fa-layer-group', __('نشاط الشركة'), __('مقاولات، تطوير عقاري، إدارة أملاك، تصنيع وتوريد. تختار ما تحتاجه، وتضيف نشاطا آخر متى شئت.')],
                ['fa-users', __('عدد المستخدمين'), __('من فريق صغير إلى مئات الموظفين، مع أدوار وصلاحيات وحدود اعتماد لكل واحد.')],
                ['fa-sitemap', __('عدد الشركات'), __('شركة واحدة أو مجموعة شركات تحت حساب واحد بتقارير موحدة.')],
            ] as [$icon, $title, $desc])
                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 p-6 text-center">
                    <span class="mx-auto w-12 h-12 rounded-xl bg-primary-600 text-white flex items-center justify-center text-lg"><i class="fas {{ $icon }}"></i></span>
                    <h3 class="mt-4 font-bold text-lg text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="mt-2 text-slate-600 dark:text-slate-300 leading-relaxed">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="py-16 bg-slate-50 dark:bg-slate-950">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-center text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('ما يشمله كل اشتراك') }}</h2>
        <p class="mt-3 text-center text-slate-600 dark:text-slate-300">{{ __('هذه الأساسيات موجودة لكل منشأة، مهما كان نشاطها.') }}</p>
        <ul class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach([
                __('العقود والفواتير الضريبية برمز QR'),
                __('سندات القبض والصرف ومتابعة المتأخرات'),
                __('محاسبة مدمجة بقيود تلقائية ودليل حسابات سعودي'),
                __('إقرارات القيمة المضافة والزكاة'),
                __('أدوار وصلاحيات وحدود اعتماد'),
                __('موقع تعريفي لمنشأتك يستقبل الطلبات'),
                __('بوابة لعملائك يتابعون منها عقودهم وفواتيرهم'),
                __('تقارير الإيرادات والتحصيل والأداء'),
                __('أربع لغات: العربية والإنجليزية والأردية والصينية'),
            ] as $feature)
                <li class="flex items-start gap-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4">
                    <i class="fas fa-circle-check text-primary-600 dark:text-primary-600 mt-1"></i>
                    <span class="text-slate-800 dark:text-slate-200">{{ $feature }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<section class="py-16 bg-white dark:bg-black">
    <div class="max-w-3xl mx-auto px-4 text-center">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">{{ __('أخبرنا عن شركتك، ونرسل لك عرضا واضحا') }}</h2>
        <p class="mt-3 text-slate-600 dark:text-slate-300">{{ __('نشاطك، وعدد موظفيك، وما تستخدمه اليوم. ونقترح عليك ما يناسبك فقط.') }}</p>
        <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
            <a href="{{ $quoteUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-600 text-white px-7 py-3.5 font-bold hover:bg-primary-700 transition">
                <i class="fas fa-file-signature"></i>{{ __('اطلب عرض سعر') }}
            </a>
            @if(\Illuminate\Support\Facades\Route::has('public.platform'))
            <a href="{{ route('public.platform') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 dark:border-slate-700 px-7 py-3.5 font-semibold text-slate-800 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-900 transition">
                {{ __('تعرف على المنصة') }}
            </a>
            @endif
        </div>
    </div>
</section>
@endsection

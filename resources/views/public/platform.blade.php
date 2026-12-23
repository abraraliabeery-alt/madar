@extends('layouts.app')

@section('title', __('مدار التفاوض للشركات — إدارة المشاريع والعقود والمحاسبة في منصة واحدة'))

@section('meta')
<meta name="description" content="{{ __('منصة سعودية تدير دورة حياة العقار كاملة: الطلبات وعروض الأسعار والعقود والتنفيذ والفوترة والتحصيل والمحاسبة، لشركات المقاولات والتطوير العقاري وإدارة الأملاك والمصانع.') }}">
<meta property="og:title" content="{{ __('مدار التفاوض للشركات') }}">
<meta property="og:description" content="{{ __('من أول طلب إلى آخر قيد محاسبي، شركتك كلها في نظام واحد.') }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ asset('images/marketing/dashboard.jpg') }}">
@endsection

@push('styles')
<style>
    .mk-brand { color: var(--brand-brown); }
    .dark .mk-brand { color: var(--brand-brown); }
    .mk-bg-brand { background-color: var(--brand-solid, var(--brand-brown)); }
    .mk-hero { background: radial-gradient(1200px 500px at 85% -10%, color-mix(in srgb, color-mix(in srgb, var(--brand-brown) 60%, #fff) 35%, transparent), transparent 60%), linear-gradient(160deg, color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 60%, #000) 0%, var(--brand-solid, var(--brand-brown)) 55%, color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 75%, #000) 100%); }
    .mk-shot { box-shadow: 0 30px 60px -20px rgba(7,40,36,.55), 0 0 0 1px rgba(255,255,255,.08); }
    .mk-card { transition: transform .2s ease, box-shadow .2s ease; }
    .mk-card:hover { transform: translateY(-3px); box-shadow: 0 18px 30px -18px rgba(var(--brand-brown-rgb), .45); }
</style>
@endpush

@section('content')
@php($registerUrl = \Illuminate\Support\Facades\Route::has('facility.onboarding.create') ? route('facility.onboarding.create') : route('register'))
@php($demoUrl = \Illuminate\Support\Facades\Route::has('public.contact.quote') ? route('public.contact.quote') : route('public.contact'))

{{-- ===== Hero ===== --}}
<section class="mk-hero text-white overflow-hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-16 lg:pt-20 lg:pb-24 grid lg:grid-cols-2 gap-12 items-center">
        <div>
            <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/20 px-4 py-1.5 text-sm">
                <i class="fas fa-location-dot"></i>
                {{ __('منصة سعودية لدورة حياة العقار') }}
            </span>
            <h1 class="mt-6 text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight text-balance">
                {{ __('من أول طلب إلى آخر قيد محاسبي، شركتك كلها في نظام واحد') }}
            </h1>
            <p class="mt-5 text-lg text-white/85 leading-relaxed max-w-xl">
                {{ __('عروض الأسعار والعقود والمشاريع والمشتريات والفواتير والتحصيل والمحاسبة مربوطة ببعضها. تدخل العملية مرة واحدة، والمنصة تكمل الباقي.') }}
            </p>
            <div class="mt-8 flex flex-col sm:flex-row gap-3">
                <a href="{{ $registerUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white text-primary-700 px-7 py-3.5 font-bold shadow-lg hover:bg-emerald-50 transition">
                    <i class="fas fa-building"></i>
                    {{ __('سجل منشأتك الآن') }}
                </a>
                <a href="{{ $demoUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/40 text-white px-7 py-3.5 font-semibold hover:bg-white/10 transition">
                    <i class="fas fa-calendar-check"></i>
                    {{ __('اطلب عرضا توضيحيا') }}
                </a>
            </div>
            <ul class="mt-8 grid sm:grid-cols-3 gap-3 text-sm text-white/85">
                <li class="flex items-center gap-2"><i class="fas fa-circle-check text-emerald-300"></i>{{ __('فاتورة ضريبية برمز QR') }}</li>
                <li class="flex items-center gap-2"><i class="fas fa-circle-check text-emerald-300"></i>{{ __('دليل حسابات سعودي جاهز') }}</li>
                <li class="flex items-center gap-2"><i class="fas fa-circle-check text-emerald-300"></i>{{ __('عربي وإنجليزي وأردو وصيني') }}</li>
            </ul>
        </div>
        <div class="relative">
            <img src="{{ asset('images/marketing/dashboard.jpg') }}" alt="{{ __('لوحة تحكم المنشأة في مدار التفاوض') }}" class="mk-shot w-full rounded-2xl" loading="eager">
            <div class="hidden sm:flex absolute -bottom-6 {{ app()->getLocale() === 'ar' ? '-right-4' : '-left-4' }} items-center gap-3 rounded-xl bg-white text-slate-900 px-4 py-3 shadow-xl">
                <span class="w-10 h-10 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><i class="fas fa-link"></i></span>
                <div class="text-sm">
                    <div class="font-bold">{{ __('الفاتورة تنشئ قيدها تلقائيا') }}</div>
                    <div class="text-slate-500">{{ __('بلا إدخال مزدوج بين الأقسام') }}</div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ===== Pain points ===== --}}
<section class="py-16 lg:py-20 bg-white dark:bg-black">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl mx-auto text-center">
            <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('هل تعرف هذه المشاكل؟') }}</h2>
            <p class="mt-3 text-slate-600 dark:text-slate-300">{{ __('أغلب شركات القطاع تدير عملها بين ملفات إكسل وبرنامج محاسبة منفصل ومجموعات واتساب.') }}</p>
        </div>
        <div class="mt-10 grid md:grid-cols-3 gap-6">
            @foreach([
                ['fa-table', __('بيانات مكررة في كل مكان'), __('العقد في ملف، والفاتورة في برنامج آخر، والدفعة في كشف ثالث. وكل اختلاف يكلف وقتا ومالا.')],
                ['fa-chart-line', __('ربحية المشروع تظهر متأخرة'), __('لا تعرف هامش المشروع الحقيقي إلا بعد انتهائه، لأن المشتريات لا تحمل عليه أولا بأول.')],
                ['fa-hourglass-half', __('متأخرات لا يتابعها أحد'), __('المستحقات تضيع بين المستخلصات والفواتير، ولا يوجد تنبيه واضح لمن تأخر ومتى.')],
            ] as [$icon, $title, $desc])
                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 p-6 bg-slate-50 dark:bg-slate-900">
                    <span class="w-11 h-11 rounded-xl bg-rose-100 text-rose-600 dark:bg-rose-900/30 dark:text-rose-300 flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
                    <h3 class="mt-4 font-bold text-lg text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="mt-2 text-slate-600 dark:text-slate-300 leading-relaxed">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
        <p class="mt-10 text-center text-lg font-semibold mk-brand">{{ __('مدار التفاوض يربط هذه الأجزاء في مسار واحد.') }}</p>
    </div>
</section>

{{-- ===== Audiences ===== --}}
<section class="py-16 lg:py-20 bg-slate-50 dark:bg-slate-950" id="audiences">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl mx-auto text-center">
            <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('مصممة لنشاطك أنت') }}</h2>
            <p class="mt-3 text-slate-600 dark:text-slate-300">{{ __('تختار نشاط شركتك، فتظهر لك الأقسام التي تخصك فقط. ويمكن للشركة الواحدة أن تجمع أكثر من نشاط.') }}</p>
        </div>
        <?php
            $allAudiences = [
            ['fa-helmet-safety', __('شركات المقاولات'), [__('جداول الكميات والجدول الزمني'), __('المستخلصات وأوامر التغيير'), __('المشتريات والمستودعات'), __('مقاولو الباطن والموقع')]],
            ['fa-city', __('المطورون العقاريون'), [__('مشاريع البيع على الخارطة'), __('خطط سداد مرتبطة بالإنجاز'), __('رسملة التكاليف على الوحدات'), __('الضمانات بعد البيع')]],
            ['fa-key', __('إدارة الأملاك والوساطة'), [__('العقارات والوحدات'), __('العقود والمستأجرون'), __('الصيانة والمعاينات'), __('التحصيل والمتأخرات')]],
            ['fa-industry', __('المصانع والموردون'), [__('طلبات العينات'), __('أوامر العمل والإنتاج'), __('أذونات التسليم'), __('أوامر التركيب')]],
        ];
            $audienceKeys = match (\App\Helpers\PlatformModeHelper::getMode()) {
                \App\Helpers\PlatformModeHelper::MODE_REAL_ESTATE => [1, 2],
                \App\Helpers\PlatformModeHelper::MODE_CONTRACTING => [0, 3],
                default => [0, 1, 2, 3],
            };
            $audiences = array_values(array_intersect_key($allAudiences, array_flip($audienceKeys)));
        ?>
        <div class="mt-10 grid sm:grid-cols-2 {{ count($audiences) > 2 ? 'lg:grid-cols-4' : 'max-w-3xl mx-auto' }} gap-6">
            @foreach($audiences as [$icon, $title, $items])
                <div class="mk-card rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6">
                    <span class="w-12 h-12 rounded-xl mk-bg-brand text-white flex items-center justify-center text-lg"><i class="fas {{ $icon }}"></i></span>
                    <h3 class="mt-4 font-bold text-lg text-slate-900 dark:text-white">{{ $title }}</h3>
                    <ul class="mt-3 space-y-2 text-slate-600 dark:text-slate-300 text-sm">
                        @foreach($items as $item)
                            <li class="flex items-start gap-2"><i class="fas fa-check mt-1 mk-brand"></i><span>{{ $item }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ===== How it works ===== --}}
<section class="py-16 lg:py-20 bg-white dark:bg-black">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-2 gap-12 items-center">
        <div>
            <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('العملية الواحدة لا تدخل مرتين') }}</h2>
            <p class="mt-3 text-slate-600 dark:text-slate-300 leading-relaxed">{{ __('العقد الذي يوقع هو نفسه الذي تصدر منه الفواتير، والفاتورة تنشئ قيدها المحاسبي، وأمر الشراء يحمل تكلفته على المشروع وبند جدول الكميات. فترى ربحية كل مشروع لحظة بلحظة.') }}</p>
            <ol class="mt-8 space-y-5">
                @foreach([
                    [__('الطلب'), __('يصل العميل من موقعك العام، أو يسجل كعميل محتمل، أو يطرح طلب تنفيذ.')],
                    [__('العرض والتعاقد'), __('عرض السعر يتحول بضغطة إلى مشروع وعقد، بالدفعة المقدمة والمحتجزات والغرامات.')],
                    [__('التنفيذ'), __('جدول الكميات والتقارير اليومية والمشتريات والمعدات، كلها مربوطة بالمشروع.')],
                    [__('الفوترة والتحصيل'), __('المستخلص المعتمد يتحول إلى فاتورة ضريبية، مع سندات القبض ومتابعة المتأخرات.')],
                    [__('المحاسبة والتشغيل'), __('قيود تلقائية ومراكز تكلفة وإقرارات، ثم إدارة الوحدات والصيانة بعد التسليم.')],
                ] as $i => [$title, $desc])
                    <li class="flex gap-4">
                        <span class="shrink-0 w-9 h-9 rounded-full mk-bg-brand text-white font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white">{{ $title }}</div>
                            <div class="text-slate-600 dark:text-slate-300 text-sm leading-relaxed">{{ $desc }}</div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
        <div>
            <img src="{{ asset('images/marketing/project.jpg') }}" alt="{{ __('ربحية المشروع ومراحله في مدار التفاوض') }}" class="w-full rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl" loading="lazy">
            <p class="mt-3 text-center text-sm text-slate-500 dark:text-slate-400">{{ __('صفحة المشروع: قيمة العقد والمفوتر والمحصل والتكاليف والربح المتوقع في مكان واحد.') }}</p>
        </div>
    </div>
</section>

{{-- ===== Differentiators ===== --}}
<section class="py-16 lg:py-20 bg-slate-50 dark:bg-slate-950">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-center text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('لماذا تختار الشركات مدار التفاوض') }}</h2>
        <div class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach([
                ['fa-file-invoice', __('متوافقة مع المتطلبات السعودية'), __('فاتورة ضريبية مبسطة برمز QR، وإقرار القيمة المضافة والزكاة وضريبة الاستقطاع، وملف حماية الأجور.')],
                ['fa-calculator', __('محاسبة مدمجة لا ملحقة'), __('كل حركة مالية تنشئ قيدها في لحظتها، مع إقفال الفترات وسجل تدقيق لا يمكن حذفه.')],
                ['fa-user-shield', __('صلاحيات بمستوى الشركات الكبيرة'), __('أدوار مفصلة، وتقييد الموظف بمشاريعه، وحدود اعتماد بالمبالغ تصعد الطلب تلقائيا.')],
                ['fa-layer-group', __('عدة شركات تحت حساب واحد'), __('مالك المجموعة يتنقل بين شركاته ويرى تقريرا موحدا لها.')],
                ['fa-globe', __('موقع تعريفي لكل منشأة'), __('واجهة بألوان شركتك وشعارها تعرض عقاراتك ومشاريعك وتستقبل الطلبات مباشرة في لوحتك.')],
                ['fa-plug', __('ربط مع أنظمتك الحالية'), __('واجهة برمجية موثقة وربط مع أنظمة محاسبة مثل قيود ووافق وأودو، ومع خدمة واثق وقوقل درايف.')],
            ] as [$icon, $title, $desc])
                <div class="mk-card rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6">
                    <span class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 mk-brand flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
                    <h3 class="mt-4 font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ===== FAQ ===== --}}
<section class="py-16 lg:py-20 bg-white dark:bg-black">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-center text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">{{ __('أسئلة قبل أن تبدأ') }}</h2>
        <div class="mt-8 space-y-3">
            @foreach([
                [__('كم يستغرق البدء؟'), __('تسجيل المنشأة يأخذ دقيقة: اسم الشركة ونشاطها. بعدها تدخل لوحتك مباشرة وتضيف أول مشروع أو عقار.')],
                [__('هل أستطيع نقل بياناتي الحالية؟'), __('نعم. في لوحة المنشأة أداة لاستيراد البيانات من ملفات إكسل، ويمكن ربط المنصة بنظام المحاسبة الذي تستخدمه.')],
                [__('هل يستطيع موظفي رؤية كل شيء؟'), __('لا. تحدد لكل موظف دوره، وتقيده بمشاريع معينة، وتضع حدود اعتماد بالمبالغ.')],
                [__('هل تناسب شركة صغيرة؟'), __('نعم. تظهر لك الأقسام التي تخص نشاطك فقط، وتتوسع معك حين تضيف أنشطة أو شركات أخرى.')],
            ] as [$q, $a])
                <details class="group rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 p-5">
                    <summary class="flex items-center justify-between cursor-pointer font-semibold text-slate-900 dark:text-white list-none">
                        <span>{{ $q }}</span>
                        <i class="fas fa-chevron-down text-sm transition group-open:rotate-180"></i>
                    </summary>
                    <p class="mt-3 text-slate-600 dark:text-slate-300 leading-relaxed">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ===== Final CTA ===== --}}
<section class="mk-hero text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
        <h2 class="text-2xl sm:text-3xl font-bold">{{ __('جاهز ترى شركتك كلها في شاشة واحدة؟') }}</h2>
        <p class="mt-3 text-white/85">{{ __('سجل منشأتك وابدأ بأول مشروع اليوم، أو احجز عرضا نشرح فيه المنصة على بيانات تشبه عملك.') }}</p>
        <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
            <a href="{{ $registerUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white text-primary-700 px-7 py-3.5 font-bold hover:bg-emerald-50 transition">
                <i class="fas fa-building"></i>{{ __('سجل منشأتك الآن') }}
            </a>
            <a href="{{ $demoUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/40 text-white px-7 py-3.5 font-semibold hover:bg-white/10 transition">
                <i class="fas fa-calendar-check"></i>{{ __('اطلب عرضا توضيحيا') }}
            </a>
        </div>
    </div>
</section>
@endsection

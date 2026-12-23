@extends('layouts.app')

@section('title', __('اطرح مشروعك واستقبل عروض المقاولين'))

@section('meta')
<meta name="description" content="{{ __('صف مشروعك مجانا، ونراجعه ونطرحه على المقاولين المسجلين، ثم نرسل لك أفضل العروض.') }}">
@endsection

@section('content')
<section class="text-white" style="background: radial-gradient(900px 380px at 85% -10%, color-mix(in srgb, color-mix(in srgb, var(--brand-brown) 60%, #fff) 35%, transparent), transparent 60%), linear-gradient(160deg,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 60%, #000) 0%,var(--brand-solid, var(--brand-brown)) 60%,color-mix(in srgb, var(--brand-solid, var(--brand-brown)) 75%, #000) 100%);">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid lg:grid-cols-2 gap-10 items-center">
        <div>
            <h1 class="text-3xl sm:text-4xl font-extrabold leading-tight">{{ __('اطرح مشروعك، ونأتيك بعروض المقاولين') }}</h1>
            <p class="mt-4 text-white/85 text-lg leading-relaxed">{{ __('صف ما تريد تنفيذه في دقيقتين. نراجع طلبك ونطرحه على المقاولين المسجلين في المنصة، ثم نتواصل معك بالعروض.') }}</p>
        </div>
        <ol class="space-y-4">
            @foreach([
                [__('تصف مشروعك'), __('النوع والمدينة والميزانية التقريبية وما تريده بالتفصيل.')],
                [__('نراجعه معك'), __('نتواصل معك لنفهم الطلب ونكمل ما ينقصه قبل طرحه.')],
                [__('نطرحه على المقاولين'), __('يظهر في سوق المنافسات دون بيانات تواصلك، ويقدم المقاولون عروضهم.')],
                [__('تختار العرض الأنسب'), __('نعرض عليك العروض مقارنة بالسعر والمدة والخبرة.')],
            ] as $i => [$stepTitle, $stepDesc])
                <li class="flex gap-4 rounded-2xl bg-white/10 border border-white/15 p-4">
                    <span class="shrink-0 w-8 h-8 rounded-full bg-white text-primary-700 font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                    <div>
                        <div class="font-bold">{{ $stepTitle }}</div>
                        <div class="text-sm text-white/80">{{ $stepDesc }}</div>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>

<section class="bg-slate-50 dark:bg-slate-950 py-12">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        @if(session('project_submitted'))
            <div class="rounded-2xl bg-white dark:bg-slate-900 border border-emerald-200 dark:border-emerald-900 p-8 text-center shadow-sm">
                <span class="mx-auto w-14 h-14 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl"><i class="fas fa-check"></i></span>
                <h2 class="mt-4 text-2xl font-bold text-slate-900 dark:text-white">{{ __('وصلنا مشروعك') }}</h2>
                <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('سنراجعه ونتواصل معك على رقم جوالك قبل طرحه على المقاولين.') }}</p>
                <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-center">
                    <a href="{{ route('public.execution.marketplace') }}" class="rounded-xl bg-primary-600 text-white font-semibold px-6 py-3">{{ __('تصفح المنافسات المفتوحة') }}</a>
                    <a href="{{ route('public.project-submissions.form') }}" class="rounded-xl border border-slate-300 dark:border-slate-700 px-6 py-3 font-semibold">{{ __('اطرح مشروعا آخر') }}</a>
                </div>
            </div>
        @else
            <form method="POST" action="{{ route('public.project-submissions.store') }}" class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 sm:p-8 shadow-sm space-y-6" novalidate>
                @csrf
                {{-- honeypot --}}
                <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

                @if($errors->any())
                    <div class="rounded-xl bg-red-50 border border-red-200 text-red-700 p-4 text-sm">
                        <ul class="list-disc ps-5 space-y-1">
                            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('عن المشروع') }}</h2>
                    <div class="mt-4 grid sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="title" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('عنوان المشروع') }} <span class="text-red-500">*</span></label>
                            <input id="title" name="title" type="text" required maxlength="200" value="{{ old('title') }}" placeholder="{{ __('مثال: تشطيب فيلا دورين في حي النرجس') }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3 focus:ring-2 focus:ring-primary-600 focus:border-transparent">
                        </div>
                        <div>
                            <label for="project_type" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('نوع المشروع') }}</label>
                            <select id="project_type" name="project_type" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                                <option value="">{{ __('اختر') }}</option>
                                @foreach($projectTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('project_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="city" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('المدينة') }}</label>
                            <input id="city" name="city" type="text" maxlength="100" value="{{ old('city') }}" placeholder="{{ __('الرياض') }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                        </div>
                        <div>
                            <label for="budget" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('الميزانية التقريبية (ريال)') }}</label>
                            <input id="budget" name="budget" type="number" min="0" step="1000" value="{{ old('budget') }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                        </div>
                        <div>
                            <label for="due_date" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('موعد البدء المطلوب') }}</label>
                            <input id="due_date" name="due_date" type="date" value="{{ old('due_date') }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="description" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('وصف المشروع') }} <span class="text-red-500">*</span></label>
                            <textarea id="description" name="description" rows="6" required minlength="20" maxlength="5000" placeholder="{{ __('المساحة، الأعمال المطلوبة، المواصفات، هل لديك مخططات أو جدول كميات...') }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">{{ old('description') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 dark:border-slate-800 pt-6">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('بيانات التواصل') }}</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">{{ __('لا تظهر للمقاولين ولا تنشر في السوق.') }}</p>
                    <div class="mt-4 grid sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('الاسم') }} <span class="text-red-500">*</span></label>
                            <input id="name" name="name" type="text" required maxlength="120" value="{{ old('name', auth()->user()?->name) }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('رقم الجوال') }} <span class="text-red-500">*</span></label>
                            <input id="phone" name="phone" type="tel" inputmode="tel" dir="ltr" required maxlength="20" value="{{ old('phone', auth()->user()?->phone_number) }}" placeholder="05xxxxxxxx" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3 text-right">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="email" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">{{ __('البريد الإلكتروني') }}</label>
                            <input id="email" name="email" type="email" maxlength="190" value="{{ old('email', auth()->user()?->email) }}" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-800 px-4 py-3">
                        </div>
                    </div>
                    <label class="mt-4 flex items-start gap-3 text-sm text-slate-700 dark:text-slate-200">
                        <input type="checkbox" name="consent" value="1" required @checked(old('consent')) class="mt-1 rounded border-slate-300 text-primary-600 focus:ring-primary-600">
                        <span>{{ __('أوافق على أن تتواصل معي المنصة بخصوص هذا المشروع، وعلى') }} <a href="{{ route('public.privacy') }}" target="_blank" rel="noopener" class="font-semibold text-primary-600 underline">{{ __('سياسة الخصوصية') }}</a>.</span>
                    </label>
                </div>

                <button type="submit" class="w-full rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-bold text-lg py-3.5 transition">
                    <i class="fas fa-paper-plane"></i> {{ __('أرسل المشروع') }}
                </button>
            </form>
        @endif
    </div>
</section>
@endsection

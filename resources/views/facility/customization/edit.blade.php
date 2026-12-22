@extends('facility.layouts.app')

@section('title', __('facilities.customization.page_title'))

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&family=Cairo:wght@400;700&family=Almarai:wght@400;700&family=IBM+Plex+Sans+Arabic:wght@400;600&family=Readex+Pro:wght@400;600&family=El+Messiri:wght@400;600&display=swap" rel="stylesheet">
@endpush

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">
                    {{ __('facilities.customization.page_title') }}
                </h1>
                <p class="mt-2 text-gray-600">
                    {{ __('facilities.customization.page_subtitle') }}
                </p>
            </div>
            <div class="flex space-x-4">
                <a href="{{ route('facility.customization.preview', $facility) }}"
                   class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg shadow-sm text-gray-700 bg-white hover:bg-gray-50 focus:ring-2 focus:ring-blue-500"
                   target="_blank">
                    <i class="fas fa-eye mr-2"></i>
                    {{ __('facilities.customization.preview') }}
                </a>
                <form action="{{ route('facility.customization.reset', $facility) }}" method="POST" class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2 border border-red-300 rounded-lg shadow-sm text-red-700 bg-white hover:bg-red-50 focus:ring-2 focus:ring-red-500"
                            onclick="return confirm('{{ __('facilities.customization.confirm_reset') }}')">
                        <i class="fas fa-undo mr-2"></i>
                        {{ __('facilities.customization.reset_to_default') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-check-circle h-5 w-5 text-green-400"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-green-700">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle h-5 w-5 text-red-400"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-red-800">{{ __('validation.errors_occurred') }}</h3>
                    <ul class="mt-2 text-sm text-red-700 list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form action="{{ route('facility.customization.update', $facility) }}" method="POST" enctype="multipart/form-data" id="customizationForm">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <!-- Main Settings Panel -->
            <div class="lg:col-span-3 space-y-6 min-w-0" id="czMain">
                <div class="cz-tabs" role="tablist" data-no-unify>
                    @foreach([
                        'identity' => ['fa-palette', __('الهوية')],
                        'home' => ['fa-house', __('الصفحة الرئيسية')],
                        'layout' => ['fa-table-columns', __('الشكل والتخطيط')],
                        'contact' => ['fa-share-nodes', __('التواصل والظهور')],
                        'advanced' => ['fa-code', __('متقدم')],
                    ] as $key => [$icon, $label])
                        <button type="button" role="tab" class="cz-tab" data-tab="{{ $key }}"><i class="fas {{ $icon }}"></i><span>{{ $label }}</span></button>
                    @endforeach
                </div>

                <!-- Color Scheme Section -->
                <div data-cz-tab="identity" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-semibold text-gray-900">
                            <i class="fas fa-palette mr-2 text-blue-600"></i>
                            {{ __('facilities.customization.color_scheme') }}
                        </h2>
                        <button type="button" onclick="toggleColorPresets()"
                                class="text-sm text-blue-600 hover:text-blue-800">
                            {{ __('facilities.customization.color_presets') }}
                        </button>
                    </div>

                    <!-- Color Presets (Hidden by default) -->
                    <div id="colorPresets" class="hidden mb-6 p-4 bg-gray-50 rounded-lg">
                        <h3 class="text-sm font-medium text-gray-900 mb-3">{{ __('facilities.customization.choose_preset') }}</h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-3" data-no-unify>
                            @foreach($presets as $key => $preset)
                                <button type="button"
                                        onclick="applyPreset('{{ $key }}', '{{ $preset['primary'] }}', '{{ $preset['secondary'] }}', '{{ $preset['accent'] }}')"
                                        class="p-3 border border-gray-200 rounded-lg hover:border-gray-300 focus:ring-2 focus:ring-blue-500 group">
                                    <div class="flex space-x-1 mb-2">
                                        <div class="w-4 h-4 rounded" style="background-color: {{ $preset['primary'] }}"></div>
                                        <div class="w-4 h-4 rounded" style="background-color: {{ $preset['secondary'] }}"></div>
                                        <div class="w-4 h-4 rounded" style="background-color: {{ $preset['accent'] }}"></div>
                                    </div>
                                    <span class="text-xs text-gray-700 group-hover:text-gray-900">{{ $preset['name'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="primary_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.primary_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="primary_color"
                                       name="primary_color"
                                       value="{{ old('primary_color', $facility->primary_color ?? '#2563eb') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="primary_color_text"
                                       value="{{ old('primary_color', $facility->primary_color ?? '#2563eb') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#2563eb">
                            </div>
                        </div>

                        <div>
                            <label for="secondary_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.secondary_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="secondary_color"
                                       name="secondary_color"
                                       value="{{ old('secondary_color', $facility->secondary_color ?? '#1e40af') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="secondary_color_text"
                                       value="{{ old('secondary_color', $facility->secondary_color ?? '#1e40af') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#1e40af">
                            </div>
                        </div>

                        <div>
                            <label for="accent_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.accent_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="accent_color"
                                       name="accent_color"
                                       value="{{ old('accent_color', $facility->accent_color ?? '#f59e0b') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="accent_color_text"
                                       value="{{ old('accent_color', $facility->accent_color ?? '#f59e0b') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#f59e0b">
                            </div>
                        </div>

                        <div>
                            <label for="background_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.background_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="background_color"
                                       name="background_color"
                                       value="{{ old('background_color', $facility->background_color ?? '#ffffff') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="background_color_text"
                                       value="{{ old('background_color', $facility->background_color ?? '#ffffff') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#ffffff">
                            </div>
                        </div>

                        <div>
                            <label for="text_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.text_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="text_color"
                                       name="text_color"
                                       value="{{ old('text_color', $facility->text_color ?? '#374151') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="text_color_text"
                                       value="{{ old('text_color', $facility->text_color ?? '#374151') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#374151">
                            </div>
                        </div>

                        <div>
                            <label for="secondary_text_color" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.secondary_text_color') }}
                            </label>
                            <div class="flex space-x-2">
                                <input type="color"
                                       id="secondary_text_color"
                                       name="secondary_text_color"
                                       value="{{ old('secondary_text_color', $facility->secondary_text_color ?? '#6b7280') }}"
                                       class="w-12 h-10 border border-gray-300 rounded cursor-pointer">
                                <input type="text"
                                       id="secondary_text_color_text"
                                       value="{{ old('secondary_text_color', $facility->secondary_text_color ?? '#6b7280') }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       pattern="^#[A-Fa-f0-9]{6}$"
                                       placeholder="#6b7280">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Typography Section -->
                <div data-cz-tab="identity" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-font mr-2 text-purple-600"></i>
                        {{ __('facilities.customization.typography') }}
                    </h2>

                    <div>
                        <label for="font_family" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('facilities.customization.font_family') }}
                        </label>
                        <select id="font_family" name="font_family" data-font-picker
                                class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            @foreach($fontOptions as $value => $label)
                                <option value="{{ $value }}" style="font-family: {{ $facility->getFontFamilyValue($value) }}"
                                        {{ old('font_family', $facility->font_family ?? 'figtree') === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Hero Section -->
                <div data-cz-tab="home" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-image mr-2 text-green-600"></i>
                        {{ __('facilities.customization.hero_section') }}
                    </h2>

                    <div class="space-y-4">
                        <div>
                            <label for="hero_background_type" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.hero_background_type') }}
                            </label>
                            <select id="hero_background_type" name="hero_background_type" onchange="toggleHeroBackground()"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="gradient" {{ old('hero_background_type', $facility->hero_background_type ?? 'gradient') === 'gradient' ? 'selected' : '' }}>
                                    {{ __('facilities.customization.gradient') }}
                                </option>
                                <option value="color" {{ old('hero_background_type', $facility->hero_background_type) === 'color' ? 'selected' : '' }}>
                                    {{ __('facilities.customization.solid_color') }}
                                </option>
                                <option value="image" {{ old('hero_background_type', $facility->hero_background_type) === 'image' ? 'selected' : '' }}>
                                    {{ __('facilities.customization.background_image') }}
                                </option>
                            </select>
                        </div>

                        <div id="hero_color_input" class="hidden">
                            <label for="hero_background_value" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.hero_background_color') }}
                            </label>
                            <input type="color"
                                   id="hero_background_value"
                                   name="hero_background_value"
                                   value="{{ old('hero_background_value', $facility->hero_background_value) }}"
                                   class="w-full h-12 border border-gray-300 rounded cursor-pointer">
                        </div>

                        <div id="hero_image_input" class="hidden">
                            <label for="hero_background_image" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.hero_background_image') }}
                            </label>
                            <input type="file"
                                   id="hero_background_image"
                                   name="hero_background_image"
                                   accept="image/*"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            <p class="mt-1 text-xs text-gray-500">{{ __('أقصى حجم 2 ميجابايت، والصيغ المسموحة JPG وPNG وGIF') }}</p>
                            @error('hero_background_image')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                            @if($facility->hero_background_type === 'image' && $facility->hero_background_value)
                                <div class="mt-2">
                                    <img src="{{ $facility->hero_background_url }}" alt="{{ __('facilities.customization.current_hero_background') }}" class="w-32 h-20 object-cover rounded">
                                </div>
                            @endif
                        </div>

                        <div>
                            <label for="hero_overlay_opacity" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.overlay_opacity') }}: <span id="opacity_value">{{ old('hero_overlay_opacity', $facility->hero_overlay_opacity ?? '20') }}%</span>
                            </label>
                            <input type="range"
                                   id="hero_overlay_opacity"
                                   name="hero_overlay_opacity"
                                   min="0" max="100" step="5"
                                   value="{{ old('hero_overlay_opacity', $facility->hero_overlay_opacity ?? '20') }}"
                                   oninput="document.getElementById('opacity_value').textContent = this.value + '%'"
                                   class="block w-full">
                        </div>
                    </div>
                </div>

                <!-- Site Sections Visibility -->
                <div data-cz-tab="home" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-list-check mr-2 text-teal-600"></i>
                        {{ __('عرض/إخفاء أقسام صفحة الموقع') }}
                    </h2>

                    @php($sectionSettings = data_get($facility->customization_settings ?? [], 'sections', []))

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @php($sections = [
                            'tpl_hero' => __('الهيرو (المقدمة)'),
                            'works' => __('الأعمال'),
                            'kpis' => __('الإحصائيات'),
                            'tiles' => __('المميزات (Tiles)'),
                            'about' => __('عن الشركة'),
                            'band' => __('بانر/عرض'),
                            'services' => __('الخدمات'),
                            'clients' => __('شريط العملاء'),
                            'testimonials' => __('آراء العملاء'),
                            'cta' => __('الدعوة لاتخاذ إجراء (CTA)'),
                            'contact' => __('التواصل'),
                            'why_choose' => __('لماذا تختارنا'),
                            'faq' => __('الأسئلة الشائعة'),
                            'products_carousel' => __('سلايدر الأعمال'),
                            'showcase_a' => __('عرض A'),
                            'showcase_b' => __('عرض B'),
                            'testimony' => __('شهادة عميل'),
                            'installments' => __('بانر التقسيط'),
                            'why_us' => __('لماذا نحن'),
                            'about_brief' => __('نبذة عن الشركة'),
                            'vision_mission' => __('الرؤية والرسالة'),
                            'goals' => __('الأهداف'),
                            'values' => __('القيم'),
                        ])

                        @foreach($sections as $key => $label)
                            @php($checked = old('sections.'.$key, data_get($sectionSettings, $key, true)))
                            <label class="flex items-center justify-between p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                                <span class="text-sm font-medium text-gray-700">{{ $label }}</span>
                                <input type="hidden" name="sections[{{ $key }}]" value="0">
                                <input type="checkbox"
                                       name="sections[{{ $key }}]"
                                       value="1"
                                       {{ $checked ? 'checked' : '' }}
                                       class="h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                            </label>
                        @endforeach
                    </div>

                    <p class="mt-3 text-xs text-gray-500">{{ __('ملاحظة: إذا ألغيت تحديد قسم سيتم إخفاؤه من صفحة الموقع العامة.') }}</p>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-palette mr-2 text-sky-600"></i>
                        {{ __('تصاميم الأقسام (4 تصاميم لكل قسم)') }}
                    </h2>

                    @php($variants = data_get($facility->customization_settings ?? [], 'variants', []))
                    @php($variantSections = [
                        'tpl_hero' => __('الهيرو (المقدمة)'),
                        'works' => __('الأعمال'),
                        'services' => __('الخدمات'),
                    ])

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach($variantSections as $key => $label)
                            @php($selected = (int) old('variants.'.$key, data_get($variants, $key, 1)))
                            <div class="p-3 border border-gray-200 rounded-lg">
                                <label class="block text-sm font-medium text-gray-700 mb-2">{{ $label }}</label>
                                <select name="variants[{{ $key }}]"
                                        class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    @for($i = 1; $i <= 4; $i++)
                                        <option value="{{ $i }}" {{ $selected === $i ? 'selected' : '' }}>{{ __('تصميم') }} {{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        @endforeach
                    </div>
                </div>

                @include('facility.customization._site_content')

                <!-- Site Services Catalog -->
                <div data-cz-tab="home" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-briefcase mr-2 text-purple-600"></i>
                        {{ __('خدمات المقاولات (اختيار الخدمات المعروضة)') }}
                    </h2>

                    @php($servicesEnabled = data_get($facility->customization_settings ?? [], 'content.services.enabled', []))

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @php($servicesCatalog = [
                            'general_contracting' => __('مقاولات عامة'),
                            'turnkey' => __('تشطيب وتسليم مفتاح'),
                            'construction' => __('أعمال إنشائية'),
                            'finishing' => __('أعمال التشطيب'),
                            'mep' => __('أعمال كهرباء وميكانيكا (MEP)'),
                            'plumbing' => __('أعمال السباكة'),
                            'electrical' => __('أعمال الكهرباء'),
                            'hvac' => __('التكييف والتهوية (HVAC)'),
                            'steel' => __('الهياكل المعدنية'),
                            'renovation' => __('ترميم وتجديد'),
                            'interior' => __('تصميم وتنفيذ داخلي'),
                            'exterior' => __('واجهات خارجية'),
                        ])

                        @foreach($servicesCatalog as $key => $label)
                            @php($checked = old('content.services.enabled.'.$key, data_get($servicesEnabled, $key, true)))
                            <label class="flex items-center justify-between p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                                <span class="text-sm font-medium text-gray-700">{{ $label }}</span>
                                <input type="hidden" name="content[services][enabled][{{ $key }}]" value="0">
                                <input type="checkbox"
                                       name="content[services][enabled][{{ $key }}]"
                                       value="1"
                                       {{ $checked ? 'checked' : '' }}
                                       class="h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                            </label>
                        @endforeach
                    </div>

                    <p class="mt-3 text-xs text-gray-500">{{ __('ملاحظة: عطل أي خدمة لإخفائها من صفحة الموقع العامة.') }}</p>
                </div>

                <!-- General Layout Settings -->
                <div data-cz-tab="layout" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-layout mr-2 text-orange-600"></i>
                        {{ __('facilities.customization.general_layout') }}
                    </h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="layout_style" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.overall_theme') }}
                            </label>
                            <select id="layout_style" name="layout_style"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['layout_styles'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('layout_style', $facility->layout_style ?? 'modern') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.theme_description') }}</p>
                        </div>

                        <div>
                            <label for="content_layout" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.content_width') }}
                            </label>
                            <select id="content_layout" name="content_layout"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['content_layouts'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('content_layout', $facility->content_layout ?? 'boxed') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.content_width_description') }}</p>
                        </div>

                        <div>
                            <label for="section_spacing" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.section_spacing') }}
                            </label>
                            <select id="section_spacing" name="section_spacing"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['section_spacings'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('section_spacing', $facility->section_spacing ?? 'normal') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.section_spacing_description') }}</p>
                        </div>

                        <div>
                            <label for="card_style" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.card_design') }}
                            </label>
                            <select id="card_style" name="card_style"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['card_styles'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('card_style', $facility->card_style ?? 'modern') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.card_design_description') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Navigation & Header -->
                <div data-cz-tab="layout" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-bars mr-2 text-indigo-600"></i>
                        {{ __('facilities.customization.navigation_header') }}
                    </h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="navigation_style" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.navigation_style') }}
                            </label>
                            <select id="navigation_style" name="navigation_style"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['navigation_styles'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('navigation_style', $facility->navigation_style ?? 'standard') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.navigation_style_description') }}</p>
                        </div>

                        <div>
                            <label for="logo_position" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.logo_position') }}
                            </label>
                            <select id="logo_position" name="logo_position"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['logo_positions'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('logo_position', $facility->logo_position ?? 'left') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.logo_position_description') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Logo Settings -->
                <div data-cz-tab="identity" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-image mr-2 text-blue-600"></i>
                        {{ __('facilities.customization.logo_settings') }}
                    </h2>

                    <div class="space-y-6">
                        <!-- Current Logo Display -->
                        @if($facility->logo_path)
                            <div class="logo-display">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    {{ __('facilities.customization.current_logo') }}
                                </label>
                                <div class="flex items-center space-x-4">
                                    <img src="{{ $facility->logo_url }}"
                                         alt="Current Logo"
                                         class="w-32 h-16 object-contain border border-gray-200 rounded">
                                    <button type="button"
                                            onclick="removeLogo()"
                                            class="px-3 py-2 text-sm text-red-600 border border-red-300 rounded-lg hover:bg-red-50 focus:ring-2 focus:ring-red-500">
                                        <i class="fas fa-trash mr-1"></i>
                                        {{ __('facilities.customization.remove_logo') }}
                                    </button>
                                </div>
                            </div>
                        @endif

                        <!-- No Logo Message (shown when no logo or after removal) -->
                        <div class="no-logo-message" @if($facility->logo_path) style="display: none;" @endif>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.current_logo') }}
                            </label>
                            <p class="text-sm text-gray-500 italic">{{ __('facilities.customization.no_logo_uploaded') }}</p>
                        </div>

                        <!-- Logo Upload -->
                        <div>
                            <label for="logo" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.upload_logo') }}
                            </label>
                            <input type="file"
                                   id="logo"
                                   name="logo"
                                   accept="image/png,image/jpeg,image/jpg,image/svg+xml"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.logo_help') }}</p>
                            @error('logo')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Logo Requirements -->
                        <div class="p-4 bg-blue-50 border border-blue-200 rounded-lg">
                            <h4 class="text-sm font-medium text-blue-800 mb-2">
                                {{ __('facilities.customization.logo_requirements') }}
                            </h4>
                            <ul class="text-xs text-blue-700 space-y-1">
                                <li>• {{ __('facilities.customization.logo_help') }}</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Interactive Elements -->
                <div data-cz-tab="layout" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-mouse-pointer mr-2 text-pink-600"></i>
                        {{ __('facilities.customization.interactive_elements') }}
                    </h2>

                    <div class="space-y-6">
                        <div>
                            <label for="button_style" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('facilities.customization.button_style') }}
                            </label>
                            <select id="button_style" name="button_style"
                                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                @foreach($layoutOptions['button_styles'] as $value => $label)
                                    <option value="{{ $value }}"
                                            {{ old('button_style', $facility->button_style ?? 'rounded') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.button_style_description') }}</p>

                            <!-- Button Preview -->
                            <div class="mt-3 p-3 bg-gray-50 rounded-lg" data-no-unify>
                                <span class="text-xs text-gray-600 mb-2 block">{{ __('facilities.customization.button_preview') }}</span>
                                <div class="flex space-x-2">
                                    <button type="button" id="button-preview-1" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium transition-colors">
                                        {{ __('facilities.customization.sample_button') }}
                                    </button>
                                    <button type="button" id="button-preview-2" class="px-4 py-2 border-2 border-blue-600 text-blue-600 text-sm font-medium transition-colors">
                                        {{ __('facilities.customization.outlined_button') }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Animation Settings -->
                        <div class="pt-6 border-t border-gray-200">
                            <h3 class="text-lg font-medium text-gray-900 mb-4">{{ __('facilities.customization.animation_effects') }}</h3>
                            <div class="space-y-4">
                                <label class="flex items-center">
                                    <input type="checkbox"
                                           id="enable_animations"
                                           name="enable_animations"
                                           value="1"
                                           {{ old('enable_animations', $facility->enable_animations ?? true) ? 'checked' : '' }}
                                           class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                                    <span class="ml-2 text-sm text-gray-700">{{ __('facilities.customization.enable_animations') }}</span>
                                    <span class="ml-2 text-xs text-gray-500">- {{ __('facilities.customization.animations_description') }}</span>
                                </label>

                                <label class="flex items-center">
                                    <input type="checkbox"
                                           id="enable_parallax"
                                           name="enable_parallax"
                                           value="1"
                                           {{ old('enable_parallax', $facility->enable_parallax ?? true) ? 'checked' : '' }}
                                           class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                                    <span class="ml-2 text-sm text-gray-700">{{ __('facilities.customization.enable_parallax') }}</span>
                                    <span class="ml-2 text-xs text-gray-500">- {{ __('facilities.customization.parallax_description') }}</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Settings -->
                <div data-cz-tab="layout" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-grip-lines mr-2 text-gray-600"></i>
                        {{ __('facilities.customization.footer_settings') }}
                    </h2>

                    <div>
                        <label for="footer_style" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('facilities.customization.footer_style') }}
                        </label>
                        <select id="footer_style" name="footer_style"
                                class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            @foreach($layoutOptions['footer_styles'] as $value => $label)
                                <option value="{{ $value }}"
                                        {{ old('footer_style', $facility->footer_style ?? 'detailed') === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.footer_style_description') }}</p>
                    </div>
                </div>

                <!-- Custom CSS -->
                <div data-cz-tab="advanced" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">
                        <i class="fas fa-code mr-2 text-red-600"></i>
                        {{ __('facilities.customization.custom_css') }}
                    </h2>

                    <div>
                        <label for="custom_css" class="block text-sm font-medium text-gray-700 mb-2">
                            {{ __('facilities.customization.additional_css') }}
                            <span class="text-gray-500">({{ __('facilities.customization.optional') }})</span>
                        </label>
                        <textarea id="custom_css"
                                  name="custom_css"
                                  rows="8"
                                  class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent font-mono text-sm"
                                  placeholder="{{ __('facilities.customization.css_placeholder') }}">{{ old('custom_css', $facility->custom_css) }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.css_warning') }}</p>
                    </div>
                </div>

            </div>

            <!-- Sidebar -->
            <div class="lg:col-span-2 space-y-6 min-w-0">

                <!-- Save Actions (stays visible while scrolling the long settings column) -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 lg:sticky lg:top-24 z-10">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">{{ __('facilities.customization.actions') }}</h3>
                    <p id="czDirty" class="hidden mb-3 text-xs font-semibold tone-text"><i class="fas fa-circle-exclamation ml-1"></i>{{ __('عندك تغييرات ما انحفظت') }}</p>
                    <div class="space-y-3">
                        <button type="submit"
                                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-4 rounded-lg transition-colors focus:ring-2 focus:ring-blue-500">
                            <i class="fas fa-save mr-2"></i>
                            {{ __('facilities.customization.save_changes') }}
                        </button>

                        <button type="button"
                                onclick="previewChanges()"
                                class="w-full bg-gray-600 hover:bg-gray-700 text-white font-medium py-3 px-4 rounded-lg transition-colors focus:ring-2 focus:ring-gray-500">
                            <i class="fas fa-eye mr-2"></i>
                            {{ __('facilities.customization.preview_changes') }}
                        </button>
                    </div>

                    <div class="mt-5 pt-4 border-t" style="border-color:var(--brand-border)">
                        <div class="flex items-center justify-between mb-2" data-no-unify>
                            <span class="text-sm font-semibold"><i class="fas fa-eye ml-1 tone-text"></i>{{ __('معاينة مباشرة') }}</span>
                            <span class="inline-flex rounded-full overflow-hidden border" style="border-color:var(--brand-border)">
                                <button type="button" class="cz-device px-3 py-1 text-xs tone-solid" data-device="desktop" title="{{ __('كمبيوتر') }}"><i class="fas fa-desktop"></i></button>
                                <button type="button" class="cz-device px-3 py-1 text-xs" data-device="mobile" title="{{ __('جوال') }}"><i class="fas fa-mobile-screen"></i></button>
                            </span>
                        </div>
                        <div id="czFrameWrap" class="cz-frame-wrap">
                            <iframe id="czFrame" title="{{ __('معاينة مباشرة') }}" loading="lazy"></iframe>
                            <div id="czLoading" class="cz-loading"><i class="fas fa-spinner fa-spin"></i></div>
                        </div>
                        <p class="text-[11px] tone-muted mt-2">{{ __('تتحدث المعاينة تلقائيا مع كل تعديل، وما ينحفظ شي إلا لما تضغط حفظ.') }}</p>
                    </div>
                </div>

                <!-- Social Media -->
                <div data-cz-tab="contact" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">
                        <i class="fas fa-share-alt mr-2 text-blue-600"></i>
                        {{ __('facilities.customization.social_media') }}
                    </h3>
                    <div class="space-y-4">
                        <div>
                            <label for="facebook_url" class="block text-sm font-medium text-gray-700 mb-1">
                                <i class="fab fa-facebook-f mr-1"></i>
                                {{ __('facilities.customization.facebook') }}
                            </label>
                            <input type="url"
                                   id="facebook_url"
                                   name="facebook_url"
                                   value="{{ old('facebook_url', $facility->facebook_url) }}"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                   placeholder="{{ __('facilities.customization.facebook_placeholder') }}">
                        </div>

                        <div>
                            <label for="instagram_url" class="block text-sm font-medium text-gray-700 mb-1">
                                <i class="fab fa-instagram mr-1"></i>
                                {{ __('facilities.customization.instagram') }}
                            </label>
                            <input type="url"
                                   id="instagram_url"
                                   name="instagram_url"
                                   value="{{ old('instagram_url', $facility->instagram_url) }}"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                   placeholder="{{ __('facilities.customization.instagram_placeholder') }}">
                        </div>

                        <div>
                            <label for="twitter_url" class="block text-sm font-medium text-gray-700 mb-1">
                                <i class="fab fa-twitter mr-1"></i>
                                {{ __('facilities.customization.twitter') }}
                            </label>
                            <input type="url"
                                   id="twitter_url"
                                   name="twitter_url"
                                   value="{{ old('twitter_url', $facility->twitter_url) }}"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                   placeholder="{{ __('facilities.customization.twitter_placeholder') }}">
                        </div>

                        <div>
                            <label for="linkedin_url" class="block text-sm font-medium text-gray-700 mb-1">
                                <i class="fab fa-linkedin-in mr-1"></i>
                                {{ __('facilities.customization.linkedin') }}
                            </label>
                            <input type="url"
                                   id="linkedin_url"
                                   name="linkedin_url"
                                   value="{{ old('linkedin_url', $facility->linkedin_url) }}"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                   placeholder="{{ __('facilities.customization.linkedin_placeholder') }}">
                        </div>
                    </div>
                </div>

                <!-- SEO Settings -->
                <div data-cz-tab="contact" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">
                        <i class="fas fa-search mr-2 text-green-600"></i>
                        {{ __('facilities.customization.seo_settings') }}
                    </h3>
                    <div class="space-y-4">
                        <div>
                            <label for="meta_description" class="block text-sm font-medium text-gray-700 mb-1">
                                {{ __('facilities.customization.meta_description') }}
                            </label>
                            <textarea id="meta_description"
                                      name="meta_description"
                                      rows="3"
                                      maxlength="160"
                                      class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                      placeholder="{{ __('facilities.customization.meta_description_placeholder') }}">{{ old('meta_description', $facility->meta_description) }}</textarea>
                            <p class="mt-1 text-xs text-gray-500">{{ __('facilities.customization.max_160_chars') }}</p>
                        </div>

                        <div>
                            <label for="meta_keywords" class="block text-sm font-medium text-gray-700 mb-1">
                                {{ __('facilities.customization.meta_keywords') }}
                            </label>
                            <input type="text"
                                   id="meta_keywords"
                                   name="meta_keywords"
                                   value="{{ old('meta_keywords', $facility->meta_keywords) }}"
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                                   placeholder="{{ __('facilities.customization.keywords_placeholder') }}">
                        </div>
                    </div>
                </div>

                <!-- Current Preview -->
                <div data-cz-tab="remove" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">{{ __('facilities.customization.current_colors') }}</h3>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.primary') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->primary_color ?? '#2563eb' }}"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.secondary') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->secondary_color ?? '#1e40af' }}"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.accent') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->accent_color ?? '#f59e0b' }}"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.text_color') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->text_color ?? '#374151' }}"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.secondary_text_color') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->secondary_text_color ?? '#6b7280' }}"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">{{ __('facilities.customization.background_color') }}</span>
                            <div class="w-8 h-8 rounded border border-gray-200" style="background-color: {{ $facility->background_color ?? '#ffffff' }}"></div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </form>
</div>

<!-- JavaScript -->
<script>
// Color picker synchronization
document.addEventListener('DOMContentLoaded', function() {
    setupColorPickers();
    toggleHeroBackground();
});

function setupColorPickers() {
    const colorInputs = ['primary_color', 'secondary_color', 'accent_color', 'background_color', 'text_color', 'secondary_text_color'];

    colorInputs.forEach(function(colorId) {
        const colorPicker = document.getElementById(colorId);
        const textInput = document.getElementById(colorId + '_text');

        if (colorPicker && textInput) {
            colorPicker.addEventListener('input', function() {
                textInput.value = this.value;
                textInput.name = colorId;
                updateButtonPreview();
            });

            textInput.addEventListener('input', function() {
                if (/^#[A-Fa-f0-9]{6}$/.test(this.value)) {
                    colorPicker.value = this.value;
                    updateButtonPreview();
                }
                this.name = colorId;
            });
        }
    });
}

function toggleColorPresets() {
    const presets = document.getElementById('colorPresets');
    presets.classList.toggle('hidden');
}

function applyPreset(presetKey, primary, secondary, accent) {
    document.getElementById('primary_color').value = primary;
    document.getElementById('primary_color_text').value = primary;
    document.getElementById('secondary_color').value = secondary;
    document.getElementById('secondary_color_text').value = secondary;
    document.getElementById('accent_color').value = accent;
    document.getElementById('accent_color_text').value = accent;
    // let the live preview and the unsaved-changes note react
    document.getElementById('primary_color').dispatchEvent(new Event('input', { bubbles: true }));

    toggleColorPresets();
}

function toggleHeroBackground() {
    const type = document.getElementById('hero_background_type').value;
    const colorInput = document.getElementById('hero_color_input');
    const imageInput = document.getElementById('hero_image_input');

    colorInput.classList.toggle('hidden', type !== 'color');
    imageInput.classList.toggle('hidden', type !== 'image');
}

function previewChanges() {
    const form = document.getElementById('customizationForm');
    const formData = new FormData(form);
    const queryString = new URLSearchParams(formData).toString();

    window.open(
        '{{ route("facility.customization.preview", $facility) }}?' + queryString,
        '_blank'
    );
}

// Update button preview based on current settings
function updateButtonPreview() {
    const buttonStyle = document.getElementById('button_style').value;
    const primaryColor = document.getElementById('primary_color').value;
    const preview1 = document.getElementById('button-preview-1');
    const preview2 = document.getElementById('button-preview-2');

    if (preview1 && preview2) {
        // Apply button style
        let borderRadius = '0.5rem'; // default rounded
        if (buttonStyle === 'square') {
            borderRadius = '0.375rem';
        } else if (buttonStyle === 'pill') {
            borderRadius = '9999px';
        }

        preview1.style.borderRadius = borderRadius;
        preview2.style.borderRadius = borderRadius;

        // Apply primary color
        if (primaryColor) {
            preview1.style.backgroundColor = primaryColor;
            preview2.style.borderColor = primaryColor;
            preview2.style.color = primaryColor;
        }
    }
}

// Setup button style change listener
document.addEventListener('DOMContentLoaded', function() {
    const buttonStyleSelect = document.getElementById('button_style');
    if (buttonStyleSelect) {
        buttonStyleSelect.addEventListener('change', updateButtonPreview);
        updateButtonPreview(); // Initial update
    }
});
</script>
<style>
    .cz-tabs { display:flex; gap:.35rem; overflow-x:auto; padding:.35rem; border-radius:1rem; background:var(--brand-bg); border:1px solid var(--brand-border); box-shadow:0 .35rem 1rem rgba(var(--brand-brown-rgb), .10); position:sticky; top:4.5rem; z-index:30; scrollbar-width:thin; }
    .cz-tab { flex:0 0 auto; display:inline-flex; align-items:center; gap:.5rem; white-space:nowrap; padding:.6rem 1rem; border-radius:.75rem; font-weight:600; font-size:.9rem; color:var(--brand-fg); background:transparent; border:0; cursor:pointer; }
    .cz-tab.is-active { background:var(--brand-brown); color:var(--brand-bg); box-shadow:0 .25rem .75rem rgba(var(--brand-brown-rgb), .25); }
    .cz-tab:not(.is-active):hover { background:rgba(var(--brand-brown-rgb), .10); }
    [data-cz-tab].cz-hidden, [data-cz-tab="remove"] { display:none !important; }
    .cz-frame-wrap { position:relative; height:max(420px, calc(100vh - 22rem)); border-radius:.75rem; overflow:hidden; border:1px solid var(--brand-border); background:var(--brand-bg); }
    .cz-frame-wrap iframe { position:absolute; top:0; border:0; transform-origin:0 0; background:#fff; }
    [dir="rtl"] .cz-frame-wrap iframe { right:0; left:auto; transform-origin:100% 0; }
    .cz-frame-wrap.is-mobile iframe { box-shadow:0 0 0 1px var(--brand-border); }
    .cz-loading { position:absolute; inset:0; display:none; align-items:center; justify-content:center; background:rgba(255,255,255,.5); color:var(--brand-brown); font-size:1.4rem; }
    .cz-frame-wrap.is-loading .cz-loading { display:flex; }
</style>
<script>
(function () {
    var form = document.getElementById('customizationForm');
    var main = document.getElementById('czMain');
    if (!form || !main) return;

    // Social + SEO cards live in the sidebar markup; show them inside the "contact" tab instead
    document.querySelectorAll('[data-cz-tab="contact"]').forEach(function (card) { main.appendChild(card); });

    // ---- Tabs
    var tabs = main.querySelectorAll('.cz-tab');
    function showTab(key) {
        tabs.forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === key); t.setAttribute('aria-selected', t.dataset.tab === key); });
        document.querySelectorAll('[data-cz-tab]').forEach(function (c) { c.classList.toggle('cz-hidden', c.dataset.czTab !== key); });
        try { sessionStorage.setItem('czTab', key); } catch (e) {}
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { showTab(t.dataset.tab); window.scrollTo({ top: main.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' }); }); });
    // Open the tab holding a validation error, otherwise the last one used
    var errorField = form.querySelector('.border-red-500, .is-invalid');
    var start = errorField && errorField.closest('[data-cz-tab]') ? errorField.closest('[data-cz-tab]').dataset.czTab : null;
    try { start = start || sessionStorage.getItem('czTab'); } catch (e) {}
    showTab(start || 'identity');

    // ---- Live preview
    var base = @json(route('facility.customization.preview', $facility));
    var frame = document.getElementById('czFrame');
    var wrap = document.getElementById('czFrameWrap');
    var device = 'desktop';
    function size() {
        var w = device === 'mobile' ? 390 : 1280;
        var scale = wrap.clientWidth / w;
        frame.style.width = w + 'px';
        frame.style.height = (wrap.clientHeight / scale) + 'px';
        frame.style.transform = 'scale(' + scale + ')';
    }
    function url() {
        var params = new URLSearchParams();
        new FormData(form).forEach(function (v, k) {
            if (k === '_token' || k === '_method' || k === 'custom_css' || v instanceof File) return;
            params.append(k, v);
        });
        params.set('embed', '1');
        return base + '?' + params.toString();
    }
    var timer;
    function refresh() {
        clearTimeout(timer);
        timer = setTimeout(function () { wrap.classList.add('is-loading'); frame.src = url(); }, 600);
    }
    frame.addEventListener('load', function () { wrap.classList.remove('is-loading'); });
    document.querySelectorAll('.cz-device').forEach(function (b) {
        b.addEventListener('click', function () {
            device = b.dataset.device;
            document.querySelectorAll('.cz-device').forEach(function (x) { x.classList.toggle('tone-solid', x === b); });
            wrap.classList.toggle('is-mobile', device === 'mobile');
            size();
        });
    });
    window.addEventListener('resize', size);
    size();
    frame.src = url();

    // ---- Unsaved changes
    var dirty = false;
    var note = document.getElementById('czDirty');
    function markDirty() { if (!dirty) { dirty = true; note && note.classList.remove('hidden'); } refresh(); }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
@endsection

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ isset($isRTL) && $isRTL ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', __('layout.navigation.home'))</title>

    @yield('meta')

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Inter:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Roboto:ital,wght@0,100;0,300;0,400;0,500;0,700;0,900;1,100;1,300;1,400;1,500;1,700;1,900&family=Open+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,300;1,400;1,500;1,600;1,700;1,800&family=Lato:ital,wght@0,100;0,300;0,400;0,700;0,900;1,100;1,300;1,400;1,700;1,900&family=Cairo:wght@200;300;400;500;600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@200;300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <link href="{{ asset('theme.css') }}?v={{ @filemtime(public_path('theme.css')) }}" rel="stylesheet">
    <script src="{{ asset('theme.js') }}?v={{ @filemtime(public_path('theme.js')) }}" defer></script>

    <!-- Alpine.js -->
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <script>
        // Every color comes from the theme the admin manages (/admin/theme-settings writes :root in theme.css).
        // Red and amber keep their own hue so errors and warnings stay recognizable.
        const mix = (name, percent, base) => ({ opacityValue = 1 } = {}) =>
            `color-mix(in srgb, color-mix(in srgb, var(${name}) ${percent}%, ${base}) calc(${opacityValue} * 100%), transparent)`;
        const scale = (name, percents) => Object.fromEntries(
            [50, 100, 200, 300, 400, 500, 600, 700, 800, 900].map((step, i) =>
                [step, mix(name, Math.abs(percents[i]), percents[i] < 0 ? 'var(--brand-fg)' : 'var(--brand-bg)')]));
        const brand = scale('--brand-brown', [6, 12, 25, 40, 60, 85, 100, -80, -65, -50]);
        const gray = scale('--brand-fg', [3, 7, 15, 30, 45, 60, 75, 88, 95, 100]);
        const brandHues = Object.fromEntries(
            ['primary', 'blue', 'indigo', 'purple', 'violet', 'fuchsia', 'pink', 'sky', 'cyan', 'teal', 'emerald', 'green', 'lime']
                .map((hue) => [hue, brand]));
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Figtree', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        figtree: ['Figtree', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        inter: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        poppins: ['Poppins', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        roboto: ['Roboto', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        'open-sans': ['Open Sans', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        lato: ['Lato', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
                        cairo: ['Cairo', 'Segoe UI', 'Tahoma', 'Arial', 'sans-serif'],
                        'ibm-plex-arabic': ['IBM Plex Sans Arabic', 'Segoe UI', 'Tahoma', 'Arial', 'sans-serif'],
                    },
                    colors: {
                        ...brandHues, secondary: gray
                    }
                }
            }
        }
    </script>

    <style>
        body { 
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            text-rendering: optimizeLegibility;
        }
        
        /* RTL Language Support */
        [dir="rtl"] {
            font-family: 'IBM Plex Sans Arabic', 'Segoe UI', Tahoma, Arial, sans-serif;
        }
        
        /* LTR Language Support */
        [dir="ltr"] {
            font-family: 'Figtree', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }

        /* RTL/LTR helpers (كما هي) */
        [x-cloak] { display: none !important; }

        .mobile-menu { display: none; }
        .mobile-menu.show { display: block; }

        .dropdown-menu { display: none; }
        .dropdown-menu.show { display: block; }

        .gradient-bg { background: var(--brand-solid); }
        .card-hover { transition: all 0.3s ease; }
        .card-hover:hover { transform: translateY(-5px); box-shadow: 0 20px 25px -5px rgba(0,0,0,.1), 0 10px 10px -5px rgba(0,0,0,.04); }
        .btn-primary { background: var(--brand-solid); transition: all .3s ease; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(0, 0, 0, .22); }
    </style>

    @stack('styles')
    @if(request()->routeIs('facility.*'))
        <link rel="manifest" href="{{ asset('employee.webmanifest') }}">
    @endif
</head>
<body class="{{ app()->getLocale() == 'ar' ? 'font-ibm-plex-arabic' : 'font-figtree' }} bg-white text-gray-900 dark:bg-black dark:text-white">
<!-- Navigation -->
<nav id="publicNav" class="sticky top-0 z-50 transition-all duration-300 dark:border-b dark:border-secondary-800"
     :class="{ 'is-scrolled bg-white/95 shadow-md backdrop-blur-md dark:bg-secondary-900/95': scrolled, 'bg-transparent shadow-none dark:bg-transparent': !scrolled }"
     x-data="{ mobileMenuOpen: false, scrolled: (window.scrollY > 10) }"
     x-on:scroll.window.throttle.50ms="scrolled = (window.scrollY > 10)">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
            <!-- Logo and Brand -->
            <div class="flex-shrink-0">
                <a href="{{ route('public.home') }}" class="inline-flex items-center p-1">
                    <span class="text-lg font-semibold">{{ __('public.home.site_title') }}</span>
                </a>
            </div>
            <div class="hidden xl:flex items-center {{ app()->getLocale() == 'ar' ? 'space-x-6 space-x-reverse' : 'space-x-6' }}">
                @php($publicMenuConfigured = \App\Models\MenuItem::where('panel', 'public')->exists())
                @php($publicMenu = \App\Services\MenuService::forPanel('public'))
                @if($publicMenuConfigured)
                    @foreach($publicMenu as $item)
                        <a href="{{ $item['href'] }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                @else
                    <a href="{{ route('public.home') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                        {{ __('layout.navigation.home') }}
                    </a>

                    @if(\App\Helpers\PlatformModeHelper::allowsRealEstate())
                        <a href="{{ route('public.products.index') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            {{ __('public.navigation.products') }}
                        </a>
                        <a href="{{ route('public.products.map') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            {{ __('public.search.map_search') }}
                        </a>
                        <a href="{{ route('public.product-requests.form') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            {{ __('layout.navigation.request_property') }}
                        </a>
                        @if(\App\Helpers\FacilityHelper::isMultiMode())
                            <a href="{{ route('public.facilities.index') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                                {{ __('layout.navigation.facilities') }}
                            </a>
                        @endif
                    @endif

                    @if(\App\Helpers\PlatformModeHelper::allowsContracting())
                        <a href="{{ route('public.execution.marketplace') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            {{ __('layout.navigation.projects') }}
                        </a>
                    @endif

                    <a href="{{ route('public.materials.index') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                        {{ __('مواد البناء') }}
                    </a>
                    <a href="{{ route('public.suppliers') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                        {{ __('layout.navigation.suppliers') }}
                    </a>
                    <a href="{{ route('public.factories') }}" class="main-nav-link whitespace-nowrap px-2 2xl:px-3 py-2 rounded-md text-sm font-medium transition-colors">
                        {{ __('layout.navigation.factories') }}
                    </a>


                @endif

                @if(\Illuminate\Support\Facades\Route::has('public.platform'))
                    <a href="{{ route('public.platform') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-semibold border border-primary-600/30 text-primary-600 bg-white/90 dark:bg-black/40 hover:bg-emerald-50 transition-colors dark:text-primary-600 dark:border-primary-600/40">
                        <i class="fas fa-briefcase text-xs"></i>
                        {{ __('للشركات') }}
                    </a>
                @endif
            </div>

            <!-- Desktop User Menu -->
            <div class="hidden xl:flex items-center {{ app()->getLocale() == 'ar' ? 'space-x-3 space-x-reverse' : 'space-x-3' }}">
                <x-language-switcher />
                <button id="theme-toggle" type="button" data-theme-toggle class="p-2 rounded-lg border border-gray-200 text-gray-700 hover:text-primary-700 hover:border-primary-300 transition-colors dark:border-secondary-800 dark:text-gray-200 dark:hover:text-white" aria-pressed="false">
                    <i class="fas fa-moon" data-icon="moon"></i>
                    <i class="fas fa-sun hidden" data-icon="sun"></i>
                </button>
                @auth
                    <!-- Notifications -->
                    <div class="relative" x-data="{ open: false }" @click.outside="open=false" @keydown.escape.window="open=false">
                        <button @click="open = !open" class="relative p-2 main-nav-link transition-colors">
                            <i class="fas fa-bell text-xl"></i>
                            @if(auth()->user()->unreadNotifications->count() > 0)
                                <span class="absolute -top-1 {{ app()->getLocale() == 'ar' ? '-right-1' : '-left-1' }} bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center">
                                        {{ auth()->user()->unreadNotifications->count() > 99 ? '99+' : auth()->user()->unreadNotifications->count() }}
                                    </span>
                            @endif
                        </button>

                        <div x-cloak :class="open ? 'show' : ''" x-transition
                             class="absolute {{ app()->getLocale() == 'ar' ? 'left-0' : 'right-0' }} mt-2 w-80 bg-white rounded-md shadow-lg py-1 z-50 max-h-96 overflow-y-auto dropdown-menu">
                            <div class="px-4 py-2 border-b border-gray-200">
                                <h3 class="text-sm font-semibold text-gray-900">{{ __('layout.notifications.title') }}</h3>
                            </div>

                            @if(auth()->user()->notifications->count() > 0)
                                @foreach(auth()->user()->notifications->take(5) as $notification)
                                    <a href="#" class="block px-4 py-3 hover:bg-gray-50 transition-colors {{ $notification->read_at ? 'opacity-75' : '' }}">
                                        <div class="flex items-start">
                                            <div class="flex-shrink-0">
                                                @if(data_get($notification->data, 'type') === 'booking_created')
                                                    <i class="fas fa-calendar-check text-green-500"></i>
                                                @elseif(data_get($notification->data, 'type') === 'new_product_added')
                                                    <i class="fas fa-home text-blue-500"></i>
                                                @elseif(data_get($notification->data, 'type') === 'booking_status_changed')
                                                    <i class="fas fa-sync-alt text-yellow-500"></i>
                                                @else
                                                    <i class="fas fa-bell text-gray-500"></i>
                                                @endif
                                            </div>
                                            <div class="flex-1 {{ app()->getLocale() == 'ar' ? 'mr-3' : 'ml-3' }}">
                                                <p class="text-sm text-gray-900">
                                                    @if(isset($notification->data['message']))
                                                        {{ $notification->data['message'] }}
                                                    @elseif(data_get($notification->data, 'type') !== null)
                                                        @if(data_get($notification->data, 'type') === 'booking_created')
                                                            {{ __('layout.notifications.types.booking_created') }}
                                                        @elseif(data_get($notification->data, 'type') === 'booking_status_changed')
                                                            {{ __('layout.notifications.types.booking_status_changed') }}
                                                        @elseif(data_get($notification->data, 'type') === 'new_product_added')
                                                            {{ __('layout.notifications.types.new_product_added') }}
                                                        @else
                                                            {{ __('layout.notifications.new_notification') }}
                                                        @endif
                                                    @else
                                                        {{ __('layout.notifications.new_notification') }}
                                                    @endif
                                                </p>
                                                <p class="text-xs text-gray-500 mt-1">{{ $notification->created_at->diffForHumans() }}</p>
                                            </div>
                                            @if(!$notification->read_at)
                                                <div class="flex-shrink-0">
                                                    <div class="w-2 h-2 bg-red-500 rounded-full"></div>
                                                </div>
                                            @endif
                                        </div>
                                    </a>
                                @endforeach

                                <div class="border-t border-gray-200 dark:border-gray-700 px-4 py-2">
                                    <a href="{{ route('client.notifications') }}" class="text-sm text-primary-600 hover:text-primary-700">
                                        {{ __('layout.notifications.view_all_notifications') }}
                                    </a>
                                </div>
                            @else
                                <div class="px-4 py-8 text-center">
                                    <i class="fas fa-bell-slash text-gray-400 text-2xl mb-2"></i>
                                    <p class="text-sm text-gray-500">{{ __('layout.notifications.no_new_notifications') }}</p>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Logged in user menu -->
                    <div class="relative" x-data="{ open: false }" @click.outside="open=false" @keydown.escape.window="open=false">
                        <button @click="open = !open" class="flex items-center {{ app()->getLocale() == 'ar' ? 'space-x-2 space-x-reverse' : 'space-x-2' }} main-nav-link px-3 py-2 rounded-md text-sm font-medium transition-colors">
                            <img src="{{ auth()->user()->avatar ?? 'https://ui-avatars.com/api/?name=' . auth()->user()->name . '&color=7C3AED&background=EBF4FF' }}"
                                 alt="{{ auth()->user()->name }}"
                                 class="w-8 h-8 rounded-full object-cover">
                            <span>{{ auth()->user()->name }}</span>
                            <i class="fas fa-chevron-down text-xs"></i>
                        </button>

                        <div x-cloak :class="open ? 'show' : ''" x-transition
                             class="absolute {{ app()->getLocale() == 'ar' ? 'left-0' : 'right-0' }} mt-2 w-48 bg-white dark:bg-gray-800 rounded-md shadow-lg py-1 z-50 dropdown-menu border border-gray-200 dark:border-gray-700">
                            @if(auth()->user()->hasRole('admin'))
                                <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <i class="fas fa-tachometer-alt {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.dashboard') }}
                                </a>
                            @endif

                            @if(auth()->user()->hasRole('facility'))
                                <a href="{{ route('facility.dashboard') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <i class="fas fa-building {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.facility_management') }}
                                </a>
                            @endif

                            @if(auth()->user()->hasRole('client'))
                                <a href="{{ route('client.dashboard') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <i class="fas fa-user {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.my_account') }}
                                </a>
                            @endif

                            <a href="{{ route('referrals.index') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                <i class="fas fa-user-plus {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('إحالاتي') }}
                            </a>

                            @if(!auth()->user()->hasRole('facility') && method_exists(auth()->user(), 'facilities') && !auth()->user()->facilities()->exists())
                                <a href="{{ route('facility.onboarding.create') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <i class="fas fa-building-user {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.convert_to_facility') }}
                                </a>
                            @endif

                            <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700">
                                <i class="fas fa-user-edit {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.edit_profile') }}
                            </a>

                            <hr class="my-1 border-t border-gray-200 dark:border-gray-700">

                            <!-- Language Switcher in Profile Menu -->
                            <div class="px-4 py-2 border-t border-gray-200 dark:border-gray-700">
                                <div class="space-y-1">
                                    <a href="{{ route('public.language.change', 'ar') }}"
                                       class="flex items-center px-2 py-1 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'ar' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                        <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                            <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                                <rect width="18" height="12" rx="2" fill="#0B7A3B"/>
                                                <path d="M4.2 6.3h8.6" stroke="#ffffff" stroke-width="1" stroke-linecap="round" opacity="0.95"/>
                                                <path d="M6.2 8.7h6.2" stroke="#ffffff" stroke-width="1" stroke-linecap="round" opacity="0.95"/>
                                            </svg>
                                        </span>
                                        <span>{{ __('layout.navigation.arabic') }}</span>
                                        @if(app()->getLocale() === 'ar')
                                            <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                        @endif
                                    </a>
                                    <a href="{{ route('public.language.change', 'en') }}"
                                       class="flex items-center px-2 py-1 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'en' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                        <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                            <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                                <rect width="18" height="12" rx="2" fill="#ffffff"/>
                                                <rect y="0" width="18" height="1" fill="#B22234"/>
                                                <rect y="2" width="18" height="1" fill="#B22234"/>
                                                <rect y="4" width="18" height="1" fill="#B22234"/>
                                                <rect y="6" width="18" height="1" fill="#B22234"/>
                                                <rect y="8" width="18" height="1" fill="#B22234"/>
                                                <rect y="10" width="18" height="1" fill="#B22234"/>
                                                <rect width="8" height="6" rx="1" fill="#3C3B6E"/>
                                                <circle cx="2" cy="2" r="0.55" fill="#ffffff"/>
                                                <circle cx="4" cy="2" r="0.55" fill="#ffffff"/>
                                                <circle cx="6" cy="2" r="0.55" fill="#ffffff"/>
                                                <circle cx="3" cy="4" r="0.55" fill="#ffffff"/>
                                                <circle cx="5" cy="4" r="0.55" fill="#ffffff"/>
                                                <circle cx="7" cy="4" r="0.55" fill="#ffffff"/>
                                            </svg>
                                        </span>
                                        <span>{{ __('layout.navigation.english') }}</span>
                                        @if(app()->getLocale() === 'en')
                                            <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                        @endif
                                    </a>

                                    <a href="{{ route('public.language.change', 'ur') }}"
                                       class="flex items-center px-2 py-1 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'ur' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                        <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                            <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                                <rect width="18" height="12" rx="2" fill="#0A7F3F"/>
                                                <rect width="4" height="12" rx="2" fill="#ffffff"/>
                                                <path d="M12.2 6.2a3.0 3.0 0 1 1-1.6-2.7a2.4 2.4 0 1 0 1.6 2.7Z" fill="#ffffff" opacity="0.95"/>
                                                <path d="M13.9 4.2l.35.95.95.05-.75.58.25.92-.8-.5-.8.5.25-.92-.75-.58.95-.05.35-.95Z" fill="#ffffff" opacity="0.95"/>
                                            </svg>
                                        </span>
                                        <span>{{ __('layout.navigation.urdu') }}</span>
                                        @if(app()->getLocale() === 'ur')
                                            <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                        @endif
                                    </a>

                                    <a href="{{ route('public.language.change', 'zh') }}"
                                       class="flex items-center px-2 py-1 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'zh' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                        <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                            <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                                <rect width="18" height="12" rx="2" fill="#DE2910"/>
                                                <path d="M4 2.2l.6 1.6 1.6.1-1.25 1 .42 1.55L4 5.6l-1.37.85.42-1.55-1.25-1 1.6-.1L4 2.2Z" fill="#FFDE00"/>
                                            </svg>
                                        </span>
                                        <span>{{ __('layout.navigation.chinese') }}</span>
                                        @if(app()->getLocale() === 'zh')
                                            <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                        @endif
                                    </a>
                                </div>
                            </div>

                            <hr class="my-1 border-t border-gray-200 dark:border-gray-700">

                            <form method="POST" action="{{ route('logout') }}" class="block">
                                @csrf
                                <button type="submit" class="w-full {{ app()->getLocale() == 'ar' ? 'text-right' : 'text-left' }} px-4 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <i class="fas fa-sign-out-alt {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.logout') }}
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" aria-label="{{ __('layout.user_menu.login') }}" title="{{ __('layout.user_menu.login') }}"
                       class="p-2 rounded-lg border border-gray-200 text-gray-700 hover:text-primary-700 hover:border-primary-300 transition-colors dark:border-secondary-800 dark:text-gray-200 dark:hover:text-white">
                        <i class="fas fa-right-to-bracket"></i>
                    </a>
                    <a href="{{ route('register') }}" aria-label="{{ __('layout.user_menu.create_account') }}" title="{{ __('layout.user_menu.create_account') }}"
                       class="p-2 rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                        <i class="fas fa-user-plus"></i>
                    </a>
                @endauth
            </div>

            <!-- Mobile menu button -->
            <div class="xl:hidden flex items-center">
                <button @click="mobileMenuOpen = !mobileMenuOpen" class="main-nav-link p-2" aria-expanded="false" :aria-expanded="mobileMenuOpen.toString()">
                    <i class="fas fa-bars text-xl"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Navigation Menu (FIXED > HERE) -->
        <div x-cloak :class="{ 'show': mobileMenuOpen }"
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="transform opacity-0 scale-95"
             x-transition:enter-end="transform opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="transform opacity-100 scale-100"
             x-transition:leave-end="transform opacity-0 scale-95"
             class="xl:hidden mobile-menu">
            <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3 bg-white dark:bg-black border-t dark:border-secondary-800">
                @php($publicMenuMobileConfigured = \App\Models\MenuItem::where('panel', 'public')->exists())
                @php($publicMenuMobile = \App\Services\MenuService::forPanel('public'))
                @if($publicMenuMobileConfigured)
                    @foreach($publicMenuMobile as $item)
                        <a href="{{ $item['href'] }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                @else
                    <a href="{{ route('public.home') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        {{ __('layout.navigation.home') }}
                    </a>

                    @if(\App\Helpers\PlatformModeHelper::allowsRealEstate())
                        <a href="{{ route('public.products.index') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            {{ __('public.navigation.products') }}
                        </a>
                        <a href="{{ route('public.products.map') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            {{ __('public.search.map_search') }}
                        </a>
                        @if(\App\Helpers\FacilityHelper::isMultiMode())
                            <a href="{{ route('public.facilities.index') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                                {{ __('layout.navigation.facilities') }}
                            </a>
                        @endif
                    @endif

                    @if(\App\Helpers\PlatformModeHelper::allowsContracting())
                        <a href="{{ route('public.execution.marketplace') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            {{ __('layout.navigation.projects') }}
                        </a>
                    @endif

                    <a href="{{ route('public.materials.index') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        {{ __('مواد البناء') }}
                    </a>
                    <a href="{{ route('public.suppliers') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        {{ __('layout.navigation.suppliers') }}
                    </a>
                    <a href="{{ route('public.factories') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        {{ __('layout.navigation.factories') }}
                    </a>
                @endif

                @if(\Illuminate\Support\Facades\Route::has('public.platform'))
                    <a href="{{ route('public.platform') }}" class="block mx-3 my-2 px-3 py-2 rounded-lg text-base font-semibold text-white bg-primary-600 text-center">
                        <i class="fas fa-briefcase text-sm"></i>
                        {{ __('مدار للشركات') }}
                    </a>
                @endif

                <div class="px-3 py-2">
                    <x-language-switcher />
                </div>

                <div class="px-3 py-2">
                    <button type="button" data-theme-toggle class="w-full flex items-center justify-between p-2 rounded-lg border border-gray-200 text-gray-700 hover:text-primary-700 hover:border-primary-300 transition-colors dark:border-secondary-800 dark:text-gray-200 dark:hover:text-white">
                        <span class="text-sm font-medium">{{ __('layout.user_menu.dark_mode') }}</span>
                        <span class="flex items-center gap-2">
                            <i class="fas fa-moon" data-icon="moon"></i>
                            <i class="fas fa-sun hidden" data-icon="sun"></i>
                        </span>
                    </button>
                </div>

                @auth
                    <hr class="my-2">
                    <div class="px-3 py-2">
                        <div class="flex items-center justify-between">
                            <span class="text-base font-medium text-gray-700">{{ __('layout.notifications.title') }}</span>
                            @if(auth()->user()->unreadNotifications->count() > 0)
                                <span class="bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center">
                                        {{ auth()->user()->unreadNotifications->count() > 99 ? '99+' : auth()->user()->unreadNotifications->count() }}
                                    </span>
                            @endif
                        </div>
                        @if(auth()->user()->notifications->count() > 0)
                            <div class="mt-2 space-y-2">
                                @foreach(auth()->user()->notifications->take(3) as $notification)
                                    <div class="flex items-start p-2 bg-gray-50 rounded">
                                        <div class="flex-shrink-0 {{ app()->getLocale() == 'ar' ? 'mr-2' : 'ml-2' }}">
                                            @if(data_get($notification->data, 'type') === 'booking_created')
                                                <i class="fas fa-calendar-check text-green-500"></i>
                                            @elseif(data_get($notification->data, 'type') === 'new_product_added')
                                                <i class="fas fa-home text-blue-500"></i>
                                            @elseif(data_get($notification->data, 'type') === 'booking_status_changed')
                                                <i class="fas fa-sync-alt text-yellow-500"></i>
                                            @else
                                                <i class="fas fa-bell text-gray-500"></i>
                                            @endif
                                        </div>
                                        <div class="flex-1">
                                            <p class="text-sm text-gray-900">
                                                @if(isset($notification->data['message']))
                                                    {{ $notification->data['message'] }}
                                                @elseif(data_get($notification->data, 'type') !== null)
                                                    @if(data_get($notification->data, 'type') === 'booking_created')
                                                        {{ __('layout.notifications.types.booking_created') }}
                                                    @elseif(data_get($notification->data, 'type') === 'booking_status_changed')
                                                        {{ __('layout.notifications.types.booking_status_changed') }}
                                                    @elseif(data_get($notification->data, 'type') === 'new_product_added')
                                                        {{ __('layout.notifications.types.new_product_added') }}
                                                    @else
                                                        {{ __('layout.notifications.new_notification') }}
                                                    @endif
                                                @else
                                                    {{ __('layout.notifications.new_notification') }}
                                                @endif
                                            </p>
                                            <p class="text-xs text-gray-500">{{ $notification->created_at->diffForHumans() }}</p>
                                        </div>
                                    </div>
                                @endforeach
                                <a href="{{ route('client.notifications') }}" class="block text-sm text-primary-600 hover:text-primary-700 text-center py-2">
                                    {{ __('layout.notifications.view_all_notifications') }}
                                </a>
                            </div>
                        @else
                            <div class="mt-2 text-center py-4">
                                <i class="fas fa-bell-slash text-gray-400 text-xl mb-2"></i>
                                <p class="text-sm text-gray-500">{{ __('layout.notifications.no_new_notifications') }}</p>
                            </div>
                        @endif
                    </div>

                    <hr class="my-2">
                    @if(auth()->user()->hasRole('admin'))
                        <a href="{{ route('admin.dashboard') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            <i class="fas fa-tachometer-alt {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.dashboard') }}
                        </a>
                    @endif

                    @if(auth()->user()->hasRole('facility'))
                        <a href="{{ route('facility.dashboard') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            <i class="fas fa-building {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.facility_management') }}
                        </a>
                    @endif

                    @if(auth()->user()->hasRole('client'))
                        <a href="{{ route('client.dashboard') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            <i class="fas fa-user {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.my_account') }}
                        </a>
                    @endif

                    @if(!auth()->user()->hasRole('facility') && method_exists(auth()->user(), 'facilities') && !auth()->user()->facilities()->exists())
                        <a href="{{ route('facility.onboarding.create') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                            <i class="fas fa-building-user {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.convert_to_facility') }}
                        </a>
                    @endif

                    <a href="{{ route('profile.edit') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        <i class="fas fa-user-edit {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.edit_profile') }}
                    </a>

                    <hr class="my-2">

                    <div class="px-3 py-2 border-t border-gray-200 dark:border-gray-700">
                        <div class="space-y-1">
                            <a href="{{ route('public.language.change', 'ar') }}"
                               class="flex items-center px-2 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'ar' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                    <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                        <rect width="18" height="12" rx="2" fill="#0B7A3B"/>
                                        <path d="M4.2 6.3h8.6" stroke="#ffffff" stroke-width="1" stroke-linecap="round" opacity="0.95"/>
                                        <path d="M6.2 8.7h6.2" stroke="#ffffff" stroke-width="1" stroke-linecap="round" opacity="0.95"/>
                                    </svg>
                                </span>
                                <span>{{ __('layout.navigation.arabic') }}</span>
                                @if(app()->getLocale() === 'ar')
                                    <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                @endif
                            </a>
                            <a href="{{ route('public.language.change', 'en') }}"
                               class="flex items-center px-2 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'en' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                    <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                        <rect width="18" height="12" rx="2" fill="#ffffff"/>
                                        <rect y="0" width="18" height="1" fill="#B22234"/>
                                        <rect y="2" width="18" height="1" fill="#B22234"/>
                                        <rect y="4" width="18" height="1" fill="#B22234"/>
                                        <rect y="6" width="18" height="1" fill="#B22234"/>
                                        <rect y="8" width="18" height="1" fill="#B22234"/>
                                        <rect y="10" width="18" height="1" fill="#B22234"/>
                                        <rect width="8" height="6" rx="1" fill="#3C3B6E"/>
                                        <circle cx="2" cy="2" r="0.55" fill="#ffffff"/>
                                        <circle cx="4" cy="2" r="0.55" fill="#ffffff"/>
                                        <circle cx="6" cy="2" r="0.55" fill="#ffffff"/>
                                        <circle cx="3" cy="4" r="0.55" fill="#ffffff"/>
                                        <circle cx="5" cy="4" r="0.55" fill="#ffffff"/>
                                        <circle cx="7" cy="4" r="0.55" fill="#ffffff"/>
                                    </svg>
                                </span>
                                <span>{{ __('layout.navigation.english') }}</span>
                                @if(app()->getLocale() === 'en')
                                    <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                @endif
                            </a>

                            <a href="{{ route('public.language.change', 'ur') }}"
                               class="flex items-center px-2 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'ur' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                    <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                        <rect width="18" height="12" rx="2" fill="#0A7F3F"/>
                                        <rect width="4" height="12" rx="2" fill="#ffffff"/>
                                        <path d="M12.2 6.2a3.0 3.0 0 1 1-1.6-2.7a2.4 2.4 0 1 0 1.6 2.7Z" fill="#ffffff" opacity="0.95"/>
                                        <path d="M13.9 4.2l.35.95.95.05-.75.58.25.92-.8-.5-.8.5.25-.92-.75-.58.95-.05.35-.95Z" fill="#ffffff" opacity="0.95"/>
                                    </svg>
                                </span>
                                <span>{{ __('layout.navigation.urdu') }}</span>
                                @if(app()->getLocale() === 'ur')
                                    <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                @endif
                            </a>

                            <a href="{{ route('public.language.change', 'zh') }}"
                               class="flex items-center px-2 py-2 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 rounded {{ app()->getLocale() === 'zh' ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300' : '' }}">
                                <span class="{{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }} leading-none flex-shrink-0" aria-hidden="true">
                                    <svg width="16" height="11" viewBox="0 0 18 12" xmlns="http://www.w3.org/2000/svg" class="block rounded-sm">
                                        <rect width="18" height="12" rx="2" fill="#DE2910"/>
                                        <path d="M4 2.2l.6 1.6 1.6.1-1.25 1 .42 1.55L4 5.6l-1.37.85.42-1.55-1.25-1 1.6-.1L4 2.2Z" fill="#FFDE00"/>
                                    </svg>
                                </span>
                                <span>{{ __('layout.navigation.chinese') }}</span>
                                @if(app()->getLocale() === 'zh')
                                    <i class="fas fa-check text-primary-600 dark:text-primary-400 {{ app()->getLocale() == 'ar' ? 'mr-auto' : 'ml-auto' }} text-xs"></i>
                                @endif
                            </a>
                        </div>
                    </div>

                    <hr class="my-2">

                    <a href="{{ route('referrals.index') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        <i class="fas fa-user-plus {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('إحالاتي') }}
                    </a>

                    <a href="{{ url('/dashboard') }}" class="main-nav-link block px-3 py-2 rounded-md text-base font-medium">
                        <i class="fas fa-gauge {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.dashboard') }}
                    </a>

                    <hr class="my-2">

                    <form method="POST" action="{{ route('logout') }}" class="block">
                        @csrf
                        <button type="submit" class="w-full {{ app()->getLocale() == 'ar' ? 'text-right' : 'text-left' }} px-3 py-2 text-red-600 hover:text-red-700 text-base font-medium">
                            <i class="fas fa-sign-out-alt {{ app()->getLocale() == 'ar' ? 'ml-2' : 'mr-2' }}"></i>{{ __('layout.user_menu.logout') }}
                        </button>
                    </form>
                @else
                    <hr class="my-2">
                    <div class="flex items-center gap-2 px-3 py-2">
                        <a href="{{ route('login') }}" aria-label="{{ __('layout.user_menu.login') }}" title="{{ __('layout.user_menu.login') }}"
                           class="p-2 rounded-lg border border-gray-200 text-gray-700 hover:text-primary-700 hover:border-primary-300 transition-colors dark:border-secondary-800 dark:text-gray-200 dark:hover:text-white">
                            <i class="fas fa-right-to-bracket"></i>
                        </a>
                        <a href="{{ route('register') }}" aria-label="{{ __('layout.user_menu.create_account') }}" title="{{ __('layout.user_menu.create_account') }}"
                           class="p-2 rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                            <i class="fas fa-user-plus"></i>
                        </a>
                    </div>
                @endauth
            </div>
        </div>
    </div>
</nav>

<!-- Main Content -->
<main>
    <!-- Global Validation Errors Display -->
    <div id="global-validation-errors" class="hidden fixed top-20 left-1/2 transform -translate-x-1/2 z-50 max-w-md w-full">
        <div class="bg-red-50 border border-red-200 rounded-md p-4 shadow-lg">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-red-400"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-red-800" id="validation-error-title">
                        {{ __('validation.errors.title') }}
                    </h3>
                    <div class="mt-2 text-sm text-red-700" id="validation-error-message"></div>
                    <div class="mt-4">
                        <button type="button" onclick="hideGlobalValidationErrors()" class="bg-red-50 text-red-700 hover:bg-red-100 px-3 py-2 rounded-md text-sm font-medium">
                            {{ __('validation.errors.close') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @yield('content')
</main>

<!-- Footer (كما هو) -->
<footer class="bg-gray-900 text-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <nav class="flex flex-wrap justify-center gap-x-6 gap-y-2 pb-6 text-sm text-gray-300" aria-label="{{ __('روابط الموقع') }}">
            @foreach([
                ['public.platform', __('مدار للشركات')],
                ['public.materials.index', __('مواد البناء')],
                ['public.pricing', __('الباقات')],
                ['public.about', __('من نحن')],
                ['public.faq', __('الأسئلة الشائعة')],
                ['public.contact', __('اتصل بنا')],
                ['public.privacy', __('سياسة الخصوصية')],
                ['public.terms', __('الشروط والأحكام')],
            ] as [$footerRoute, $footerLabel])
                @if(\Illuminate\Support\Facades\Route::has($footerRoute))
                    <a href="{{ route($footerRoute) }}" class="text-white opacity-75 hover:opacity-100 transition-opacity">{{ $footerLabel }}</a>
                @endif
            @endforeach
        </nav>
        <div class="border-t border-gray-800 pt-8 text-center text-sm text-gray-400">
            <p>&copy; {{ date('Y') }} {{ __('public.home.site_title') }}. {{ __('layout.footer.all_rights_reserved') }}</p>
        </div>
    </div>
</footer>

<!-- Bootstrap JS (اختياري) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Global Validation Error Handler (كما هو) -->
<script>
    // Global validation error handling
    window.showGlobalValidationErrors = function(errors) {
        const container = document.getElementById('global-validation-errors');
        const title = document.getElementById('validation-error-title');
        const message = document.getElementById('validation-error-message');

        if (!container) return;

        // Clear previous errors
        message.innerHTML = '';

        // Create error list
        let errorHtml = '<ul class="list-disc list-inside space-y-1">';
        if (typeof errors === 'string') {
            errorHtml += `<li>${errors}</li>`;
        } else if (Array.isArray(errors)) {
            errors.forEach(error => {
                errorHtml += `<li>${error}</li>`;
            });
        } else if (typeof errors === 'object') {
            Object.keys(errors).forEach(key => {
                if (Array.isArray(errors[key])) {
                    errors[key].forEach(error => {
                        errorHtml += `<li>${error}</li>`;
                    });
                } else {
                    errorHtml += `<li>${errors[key]}</li>`;
                }
            });
        }
        errorHtml += '</ul>';

        message.innerHTML = errorHtml;
        container.classList.remove('hidden');

        // Auto-hide after 10 seconds
        setTimeout(() => {
            hideGlobalValidationErrors();
        }, 10000);
    };

    window.hideGlobalValidationErrors = function() {
        const container = document.getElementById('global-validation-errors');
        if (container) {
            container.classList.add('hidden');
        }
    };

    // Intercept form submissions to handle validation errors
    document.addEventListener('DOMContentLoaded', function() {
        // Handle Laravel validation errors from session
        @if($errors->any())
        showGlobalValidationErrors(@json($errors->all()));
        @endif

        // Intercept form submissions
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (form.tagName === 'FORM') {
                // Store form data for potential resubmission
                form.dataset.submitting = 'true';
            }
        });

        // Handle AJAX form submissions
        document.addEventListener('ajax:error', function(e) {
            const response = e.detail[0];
            if (response && response.responseJSON && response.responseJSON.errors) {
                showGlobalValidationErrors(response.responseJSON.errors);
            } else if (response && response.responseJSON && response.responseJSON.message) {
                showGlobalValidationErrors(response.responseJSON.message);
            }
        });

        // Handle fetch API errors
        window.addEventListener('unhandledrejection', function(e) {
            if (e.reason && e.reason.errors) {
                showGlobalValidationErrors(e.reason.errors);
            }
        });
    });

    // Utility function to show success messages
    window.showGlobalSuccessMessage = function(message) {
        const container = document.getElementById('global-validation-errors');
        const title = document.getElementById('validation-error-title');
        const messageDiv = document.getElementById('validation-error-message');

        if (!container) return;

        // Change styling to success
        container.querySelector('.bg-red-50').classList.remove('bg-red-50', 'border-red-200');
        container.querySelector('.bg-red-50').classList.add('bg-green-50', 'border-green-200');
        container.querySelector('.text-red-400').classList.remove('text-red-400');
        container.querySelector('.text-red-400').classList.add('text-green-400');
        container.querySelector('.fas.fa-exclamation-triangle').classList.remove('fa-exclamation-triangle');
        container.querySelector('.fas').classList.add('fa-check-circle');

        title.classList.remove('text-red-800');
        title.classList.add('text-green-800');
        title.textContent = '{{ __("validation.success.title") }}';

        messageDiv.classList.remove('text-red-700');
        messageDiv.classList.add('text-green-700');
        messageDiv.innerHTML = `<p>${message}</p>`;

        container.classList.remove('hidden');

        // Auto-hide after 5 seconds
        setTimeout(() => {
            hideGlobalValidationErrors();
        }, 5000);
    };

    // Utility function to show info messages
    window.showGlobalInfoMessage = function(message) {
        const container = document.getElementById('global-validation-errors');
        const title = document.getElementById('validation-error-title');
        const messageDiv = document.getElementById('validation-error-message');

        if (!container) return;

        // Change styling to info
        container.querySelector('.bg-red-50').classList.remove('bg-red-50', 'border-red-200');
        container.querySelector('.bg-red-50').classList.add('bg-blue-50', 'border-blue-200');
        container.querySelector('.text-red-400').classList.remove('text-red-400');
        container.querySelector('.text-red-400').classList.add('text-blue-400');
        container.querySelector('.fas.fa-exclamation-triangle').classList.remove('fa-exclamation-triangle');
        container.querySelector('.fas').classList.add('fa-info-circle');

        title.classList.remove('text-red-800');
        title.classList.add('text-blue-800');
        title.textContent = '{{ __("validation.info.title") }}';

        messageDiv.classList.remove('text-red-700');
        messageDiv.classList.add('text-blue-700');
        messageDiv.innerHTML = `<p>${message}</p>`;

        container.classList.remove('hidden');

        // Auto-hide after 7 seconds
        setTimeout(() => {
            hideGlobalValidationErrors();
        }, 7000);
    };
</script>

@include('partials.form-assist')
@stack('scripts')

@include('facility.partials.live-notifications')
</body>
</html>

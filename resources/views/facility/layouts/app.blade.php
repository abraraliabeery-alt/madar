@extends('layouts.dashboard')

@php
    $panelRoutes = [
        'notifications_index' => '#',
        'notifications_latest' => '#',
        'search_global' => null,
        'search_results' => null,
    ];
    $panelShowQuickActions = false;
    $panelEnableNotifications = false;
    $panelEnableGlobalSearch = false;
    $facility = Auth::user()?->mainFacility()?->load('facilityCategory');
    $facilityMode = $facility?->facilityCategory?->platform_mode;
    $facilityMenuConfigured = \App\Models\MenuItem::where('panel', 'facility')->exists();
    $facilityMenu = $facilityMenuConfigured
        ? \App\Services\MenuService::forPanel('facility', $facilityMode, $facility)
        : [];

    // التصنيفات الفرعية للعقارات (تظهر تحت عنصر "العقارات" في القائمة)
    $reRoot = \App\Models\Category::whereNull('parent_id')
        ->whereHas('translations', function ($q) {
            $q->where('name', 'Real Estate')->orWhere('name', 'like', '%عقار%');
        })
        ->with('children.translations')
        ->first();
    if (!$reRoot) {
        $reRoot = \App\Models\Category::whereNull('parent_id')
            ->whereHas('children')
            ->with('children.translations')
            ->first();
    }
    $realEstateSubCategories = $reRoot?->children ?? collect();
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/field-mobile.css') }}?v={{ @filemtime(public_path('css/field-mobile.css')) }}">
    @if(request()->routeIs('facility.home-v2', 'facility.users.employee-dashboard', 'facility.dashboard', 'facility.index'))
        <link rel="stylesheet" href="{{ asset('css/facility-boards.css') }}?v={{ filemtime(public_path('css/facility-boards.css')) }}">
    @endif
    @if(request()->routeIs('facility.tasks.index', 'facility.contracts.index', 'facility.invoices.index'))
        <link rel="stylesheet" href="{{ asset('css/facility-lists.css') }}?v={{ filemtime(public_path('css/facility-lists.css')) }}">
    @endif
    <meta name="theme-color" content="#4f46e5">
    <style>
        /* the Tailwind build lacks this utility: amounts and dates in tables must stay on one line */
        .dash-content .whitespace-nowrap, .dash-content .whitespace-nowrap > .flex { white-space: nowrap; }
        /* Bootstrap underlines every <a>; links styled as buttons, chips or cards should not look like text links. */
        .dash-content a.btn, .dash-content a.inline-flex, .dash-content a.flex, .dash-content a.block,
        .dash-content a.card, .dash-content a.list-group-item, .dash-content a.badge,
        .dash-content a[class*="rounded"], .dash-content a[class*="px-"] { text-decoration: none; }

        /* نجمة المفضلة بجانب روابط القائمة */
        .nav-fav-star { opacity: 0; font-size: .7rem; color: var(--brand-fg); transition: opacity .15s; padding: .25rem; }
        .nav-link:hover .nav-fav-star, .nav-fav-star.fas { opacity: .45; }
        .nav-fav-star:hover, .nav-fav-star.fas:hover { opacity: 1 !important; }
        .nav-fav-star.fas { color: #eab308; }
        .fav-section-label { font-size: .72rem; font-weight: 600; letter-spacing: .02em; opacity: .55; padding: .5rem 1rem .15rem; color: var(--brand-fg); }

        /* توحيد حقول الترجمة مع حقول النماذج (Bootstrap form-control ← نفس شكل Tailwind) */
        [data-tr-repeater] input.form-control, [data-tr-repeater] textarea.form-control {
            border-radius: .5rem; border: 1px solid #d1d5db; font-size: .875rem; padding: .5rem .75rem; width: 100%;
        }
        [data-tr-repeater] .form-control:focus { border-color: var(--brand-brown, #6366f1); box-shadow: 0 0 0 1px var(--brand-brown, #6366f1); }
    </style>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        const brand = {
            50: 'color-mix(in srgb, var(--brand-brown) 6%, var(--brand-bg))',
            100: 'color-mix(in srgb, var(--brand-brown) 12%, var(--brand-bg))',
            200: 'color-mix(in srgb, var(--brand-brown) 25%, var(--brand-bg))',
            300: 'color-mix(in srgb, var(--brand-brown) 40%, var(--brand-bg))',
            400: 'color-mix(in srgb, var(--brand-brown) 60%, var(--brand-bg))',
            500: 'color-mix(in srgb, var(--brand-brown) 85%, var(--brand-bg))',
            600: 'var(--brand-brown)',
            700: 'color-mix(in srgb, var(--brand-brown) 80%, #000)',
            800: 'color-mix(in srgb, var(--brand-brown) 65%, #000)',
            900: 'color-mix(in srgb, var(--brand-brown) 50%, #000)'
        };
        const gray = {
            50: 'color-mix(in srgb, var(--brand-fg) 3%, var(--brand-bg))',
            100: 'color-mix(in srgb, var(--brand-fg) 7%, var(--brand-bg))',
            200: 'color-mix(in srgb, var(--brand-fg) 15%, var(--brand-bg))',
            300: 'color-mix(in srgb, var(--brand-fg) 30%, var(--brand-bg))',
            400: 'color-mix(in srgb, var(--brand-fg) 45%, var(--brand-bg))',
            500: 'color-mix(in srgb, var(--brand-fg) 60%, var(--brand-bg))',
            600: 'color-mix(in srgb, var(--brand-fg) 75%, var(--brand-bg))',
            700: 'color-mix(in srgb, var(--brand-fg) 88%, var(--brand-bg))',
            800: 'color-mix(in srgb, var(--brand-fg) 95%, var(--brand-bg))',
            900: 'var(--brand-fg)'
        };
        tailwind.config = {
            corePlugins: { preflight: false },
            theme: {
                extend: {
                    colors: {
                        blue: brand, indigo: brand, purple: brand, sky: brand, teal: brand,
                        // Status hues follow the brand too (same as Bootstrap's success/warning/danger in theme.css)
                        red: brand, rose: brand, pink: brand, orange: brand, amber: brand, yellow: brand,
                        lime: brand, green: brand, emerald: brand, cyan: brand, violet: brand, fuchsia: brand,
                        gray: gray, white: 'var(--brand-bg)', black: 'var(--brand-fg)'
                    }
                }
            }
        };
    </script>
@endpush

@section('panel_title', '')

@section('sidebar')
    @php
        $facilityGroupIcons = [
            'main' => 'fas fa-house',
            'real_estate' => 'fas fa-building',
            'contracting' => 'fas fa-helmet-safety',
            'financial' => 'fas fa-coins',
            'accounting' => 'fas fa-calculator',
            'reports' => 'fas fa-chart-line',
            'administration' => 'fas fa-users-gear',
            'hr' => 'fas fa-id-badge',
            'manufacturing' => 'fas fa-industry',
        ];
        $facilityGroup = fn (string $key) => [
            'key' => $key,
            'label' => __('facility.sidebar.groups.' . $key),
            'icon' => $facilityGroupIcons[$key] ?? null,
        ];
    @endphp
    <aside class="sidebar sb-nav">
        @include('layouts.partials.sidebar-brand', [
            'icon' => 'fas fa-building',
            'title' => $facility ? $facility->trName() : __('facility.dashboard.title'),
            'badge' => $facility?->facilityCategory ? ($facility->facilityCategory->getTranslatedName() ?: \App\Helpers\LanguageHelper::label($facility->facilitycategory->display_name)) : null,
        ])
        @include('facility.partials.company-switcher', ['facility' => $facility])

        <div class="nav-scroll">
            <div class="nav flex-column">
                <div id="favSection" class="d-none"
                     data-add="{{ __('تثبيت في المفضلة') }}" data-remove="{{ __('إزالة من المفضلة') }}">
                    <div class="fav-section-label"><i class="fas fa-star me-1" style="color:#eab308"></i>{{ __('مفضلتي') }}</div>
                    <div id="favList"></div>
                </div>
                @if($facilityMenuConfigured && count($facilityMenu))
                    @php($currentGroup = null)
                    @foreach($facilityMenu as $item)
                        @if(($item['group'] ?? null) !== $currentGroup)
                            @if($currentGroup !== null)
                                @include('layouts.partials.sidebar-group-close')
                            @endif
                            @php($currentGroup = $item['group'])
                            @if($currentGroup !== null)
                                @include('layouts.partials.sidebar-group-open', $facilityGroup($currentGroup))
                            @endif
                        @endif
                        @if($item['key'] === 'products' && $realEstateSubCategories->isNotEmpty())
                            @php($productsOpen = request()->routeIs('facility.products.*') || request()->routeIs('facility.categories.products'))
                            <div class="sb-collapsible sidebar-sub" data-sb-key="s:products">
                                <button type="button" class="nav-link {{ $productsOpen ? 'active' : '' }}" data-sb-toggle aria-expanded="false">
                                    <i class="{{ $item['icon'] ?? 'fas fa-box' }}"></i>
                                    <span>{{ $item['label'] }}</span>
                                    <i class="fas fa-chevron-down sidebar-group-chevron ms-auto"></i>
                                </button>
                                <div class="sidebar-group-items"><div>
                                    @if(\App\Support\FacilityAccess::canOpen('facility.products.index'))
                                    <a href="{{ route('facility.products.index') }}" class="nav-link nav-sub {{ request()->routeIs('facility.products.index') ? 'active' : '' }}">
                                        <i class="fas fa-list"></i>
                                        <span>{{ __('facility.sidebar.all_products') }}</span>
                                    </a>
                                    @endif
                                    @foreach($realEstateSubCategories as $subCategory)
                                        <a href="{{ route('facility.categories.products', $subCategory) }}"
                                           class="nav-link nav-sub {{ request()->routeIs('facility.categories.products') && request()->route('category')?->id === $subCategory->id ? 'active' : '' }}">
                                            <i class="fas fa-angle-left"></i>
                                            <span>{{ $subCategory->getTranslatedName() }}</span>
                                        </a>
                                    @endforeach
                                </div></div>
                            </div>
                            @continue
                        @endif
                        @php($isActive = $item['route_name'] ? (request()->routeIs($item['route_name']) || (str_ends_with($item['route_name'], '.index') && request()->routeIs(mb_substr($item['route_name'], 0, -6) . '.*'))) : false)
                        <a href="{{ $item['href'] }}" class="nav-link {{ $isActive ? 'active' : '' }} {{ !empty($item['sub']) ? 'nav-sub' : '' }}">
                            <i class="{{ $item['icon'] ?? 'fas fa-circle' }}"></i>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                    @if($currentGroup !== null)
                        @include('layouts.partials.sidebar-group-close')
                    @endif
                @else
                @if(\App\Support\FacilityAccess::isOwnerLevel(auth()->user()))
                <a href="{{ route('facility.dashboard') }}" class="nav-link {{ request()->routeIs('facility.dashboard') || request()->routeIs('facility.index') ? 'active' : '' }}">
                    <i class="fas fa-home"></i>
                    <span>{{ __('facility.dashboard.title') }}</span>
                </a>
                @endif

                @if($facility?->facilityCategory?->isContracting() ?? true)
                    @if(\App\Support\FacilityAccess::canOpen('facility.users.employee-dashboard'))
                    <a href="{{ route('facility.users.employee-dashboard') }}" class="nav-link {{ request()->routeIs('facility.users.employee-dashboard') ? 'active' : '' }}">
                        <i class="fas fa-user-check"></i>
                        <span>{{ __('مساحتي') }}</span>
                    </a>
                    @endif
                @endif

                {{-- ترتيب القائمة يتبع تسلسل الشغل: فرص ← تسعير ← تنفيذ ← مشتريات ← فوترة وتحصيل ← محاسبة وتقارير ← إدارة --}}

                @if($facility?->facilityCategory?->isRealEstate() ?? true)
                    @include('layouts.partials.sidebar-group-open', $facilityGroup('real_estate'))

                    @if(\App\Support\FacilityAccess::canOpen('facility.products.index'))
                    <a href="{{ route('facility.products.index') }}" class="nav-link {{ request()->routeIs('facility.products.*') ? 'active' : '' }}">
                        <i class="fas fa-box"></i>
                        <span>{{ __('facility.sidebar.products') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.owners.index'))
                    <a href="{{ route('facility.owners.index') }}" class="nav-link {{ request()->routeIs('facility.owners.*') ? 'active' : '' }}">
                        <i class="fas fa-user-tie"></i>
                        <span>{{ __('facility.sidebar.owners') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.tenants.index'))
                    <a href="{{ route('facility.tenants.index') }}" class="nav-link {{ request()->routeIs('facility.tenants.*') ? 'active' : '' }}">
                        <i class="fas fa-user-check"></i>
                        <span>{{ __('facility.sidebar.tenants') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.maintenance.index'))
                    <a href="{{ route('facility.maintenance.index') }}" class="nav-link {{ request()->routeIs('facility.maintenance.*') ? 'active' : '' }}">
                        <i class="fas fa-screwdriver-wrench"></i>
                        <span>{{ __('facility.sidebar.maintenance') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.leads.index'))
                    <a href="{{ route('facility.leads.index') }}" class="nav-link {{ request()->routeIs('facility.leads.*') ? 'active' : '' }}">
                        <i class="fas fa-user-plus"></i>
                        <span>{{ __('facility.sidebar.leads') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.bookings.index'))
                    <a href="{{ route('facility.bookings.index') }}" class="nav-link {{ request()->routeIs('facility.bookings.*') ? 'active' : '' }}">
                        <i class="fas fa-calendar-check"></i>
                        <span>{{ __('facility.sidebar.bookings') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.offers.index'))
                    <a href="{{ route('facility.offers.index') }}" class="nav-link {{ request()->routeIs('facility.offers.*') ? 'active' : '' }}">
                        <i class="fas fa-tag"></i>
                        <span>{{ __('facility.sidebar.offers') }}</span>
                    </a>
                    @endif
                    @include('layouts.partials.sidebar-group-close')
                @endif

                @if($facility?->facilityCategory?->isContracting() ?? true)
                    @include('layouts.partials.sidebar-group-open', $facilityGroup('contracting'))

                    <a href="{{ route('facility.field') }}" class="nav-link {{ request()->routeIs('facility.field') ? 'active' : '' }}">
                        <i class="fas fa-mobile-screen-button"></i>
                        <span>{{ __('الميدان') }}</span>
                    </a>

                    {{-- Leads: already listed in the real-estate group when the company has both --}}
                    @if(!($facility?->facilityCategory?->isRealEstate() ?? true) && \App\Support\FacilityAccess::canOpen('facility.leads.index'))
                    <a href="{{ route('facility.leads.index') }}" class="nav-link {{ request()->routeIs('facility.leads.*') ? 'active' : '' }}">
                        <i class="fas fa-user-plus"></i>
                        <span>{{ __('العملاء المحتملون') }}</span>
                    </a>
                    @endif

                    {{-- Building materials: factories and suppliers list their products; customers ask for quotes --}}
                    @if(!($facility?->facilityCategory?->isRealEstate() ?? true) && \App\Support\FacilityAccess::canOpen('facility.products.index'))
                    <a href="{{ route('facility.products.index') }}" class="nav-link {{ request()->routeIs('facility.products.*') ? 'active' : '' }}">
                        <i class="fas fa-cubes"></i>
                        <span>{{ __('منتجاتي (مواد البناء)') }}</span>
                    </a>
                    @endif
                    @if(\App\Support\FacilityAccess::canOpen('facility.material-quotes.index'))
                    @php($newMaterialQuotes = $facility && \Illuminate\Support\Facades\Schema::hasTable('material_quote_requests') ? \App\Models\MaterialQuoteRequest::where('facility_id', $facility->id)->where('status', 'new')->count() : 0)
                    <a href="{{ route('facility.material-quotes.index') }}" class="nav-link {{ request()->routeIs('facility.material-quotes.*') ? 'active' : '' }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>{{ __('طلبات أسعار منتجاتي') }}</span>
                        @if($newMaterialQuotes > 0)<span class="badge rounded-pill bg-danger ms-auto">{{ $newMaterialQuotes }}</span>@endif
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.tenders.index'))
                    <a href="{{ route('facility.tenders.index') }}" class="nav-link {{ request()->routeIs('facility.tenders.*') ? 'active' : '' }}">
                        <i class="fas fa-magnifying-glass-chart"></i>
                        <span>{{ __('facility.tenders.title') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.execution-requests.workspace'))
                    <a href="{{ route('facility.execution-requests.workspace') }}" class="nav-link {{ request()->routeIs('facility.execution-requests.*') ? 'active' : '' }}">
                        <i class="fas fa-gavel"></i>
                        <span>{{ __('facility.execution_requests.title') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.quotes.index'))
                    <a href="{{ route('facility.quotes.index') }}" class="nav-link {{ request()->routeIs('facility.quotes.*') ? 'active' : '' }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>{{ __('facility.quotes.title') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.projects.index'))
                    <a href="{{ route('facility.projects.index') }}" class="nav-link {{ request()->routeIs('facility.projects.*') ? 'active' : '' }}">
                        <i class="fas fa-hard-hat"></i>
                        <span>{{ __('layout.fl_execution_projects') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.tasks.index'))
                    <a href="{{ route('facility.tasks.index') }}" class="nav-link {{ request()->routeIs('facility.tasks.*') ? 'active' : '' }}">
                        <i class="fas fa-list-check"></i>
                        <span>{{ __('facility.tasks.title') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.visits.index'))
                    <a href="{{ route(\App\Support\FacilityAccess::can(auth()->user(), 'contracting.visits.manage') ? 'facility.visits.index' : 'facility.visits.mine') }}" class="nav-link {{ request()->routeIs('facility.visits.*') ? 'active' : '' }}">
                        <i class="fas fa-map-location-dot"></i>
                        <span>{{ __('layout.fl_visits_reps') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.procurement.index'))
                    <a href="{{ route('facility.procurement.index') }}" class="nav-link {{ request()->routeIs('facility.procurement.*') ? 'active' : '' }}">
                        <i class="fas fa-cart-shopping"></i>
                        <span>{{ __('layout.fl_procurement_suppliers') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.suppliers.index'))
                    <a href="{{ route('facility.suppliers.index') }}" class="nav-link {{ request()->routeIs('facility.suppliers.*') ? 'active' : '' }}">
                        <i class="fas fa-truck-field"></i>
                        <span>{{ __('سجل الموردين') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.rfqs.index'))
                    <a href="{{ route('facility.rfqs.index') }}" class="nav-link {{ request()->routeIs('facility.rfqs.*') ? 'active' : '' }}">
                        <i class="fas fa-scale-balanced"></i>
                        <span>{{ __('طلبات عروض الأسعار') }}</span>
                    </a>
                    @endif
                    @include('layouts.partials.sidebar-group-close')
                @endif

                @include('layouts.partials.sidebar-group-open', $facilityGroup('financial'))

                @if(\App\Support\FacilityAccess::canOpen('facility.contracts.index'))
                <a href="{{ route('facility.contracts.index') }}" class="nav-link {{ request()->routeIs('facility.contracts.*') ? 'active' : '' }}">
                    <i class="fas fa-file-signature"></i>
                    <span>{{ __('facility.sidebar.contracts') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.invoices.index'))
                <a href="{{ route('facility.invoices.index') }}" class="nav-link {{ request()->routeIs('facility.invoices.*') ? 'active' : '' }}">
                    <i class="fas fa-file-invoice"></i>
                    <span>{{ __('facility.sidebar.invoices') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.payments.index'))
                <a href="{{ route('facility.payments.index') }}" class="nav-link {{ request()->routeIs('facility.payments.*') ? 'active' : '' }}">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>{{ __('facility.sidebar.payments') }}</span>
                </a>
                @endif

                @if($facility?->isContractor() && \App\Support\FacilityAccess::canOpen('facility.guarantees.index'))
                <a href="{{ route('facility.guarantees.index') }}" class="nav-link {{ request()->routeIs('facility.guarantees.*') ? 'active' : '' }}">
                    <i class="fas fa-shield-halved"></i>
                    <span>{{ __('الضمانات البنكية') }}</span>
                </a>
                @endif
                @if($facility?->isContractor())
                @foreach([['facility.workspace.index', 'fa-handshake', 'مساحات المشاريع المشتركة', 'facility.workspace.*'], ['facility.subcontractors.index', 'fa-people-carry-box', 'سجل مقاولي الباطن', 'facility.subcontractors.*'], ['facility.equipment.index', 'fa-truck-monster', 'المعدات والآليات', 'facility.equipment.*'], ['facility.warehouses.index', 'fa-warehouse', 'المستودعات', 'facility.warehouses.*'], ['facility.petty-cash.index', 'fa-wallet', 'العهد النقدية', 'facility.petty-cash.*'], ['facility.hse.index', 'fa-helmet-safety', 'الجودة والسلامة', 'facility.hse.*'], ['facility.submittals.index', 'fa-clipboard-check', 'اعتماد المواد', 'facility.submittals.*']] as [$navRoute, $navIcon, $navLabel, $navActive])
                @if(\App\Support\FacilityAccess::canOpen($navRoute))
                <a href="{{ route($navRoute) }}" class="nav-link {{ request()->routeIs($navActive) ? 'active' : '' }}">
                    <i class="fas {{ $navIcon }}"></i>
                    <span>{{ __($navLabel) }}</span>
                </a>
                @endif
                @endforeach
                @endif

                @foreach([['facility.accounting.journals.index', 'fa-book', 'قيود اليومية', 'facility.accounting.journals.*'], ['facility.accounting.fixed-assets.index', 'fa-building', 'الأصول الثابتة', 'facility.accounting.fixed-assets.*'], ['facility.accounting.fiscal-years.index', 'fa-calendar-check', 'الإقفال السنوي', 'facility.accounting.fiscal-years.*'], ['facility.accounting.posting-accounts.index', 'fa-link', 'ربط الحسابات', 'facility.accounting.posting-accounts.*'], ['facility.accounting.real-estate.index', 'fa-city', 'التطوير العقاري', 'facility.accounting.real-estate.*']] as [$navRoute, $navIcon, $navLabel, $navActive])
                @if(\App\Support\FacilityAccess::canOpen($navRoute))
                <a href="{{ route($navRoute) }}" class="nav-link {{ request()->routeIs($navActive) ? 'active' : '' }}">
                    <i class="fas {{ $navIcon }}"></i>
                    <span>{{ __($navLabel) }}</span>
                </a>
                @endif
                @endforeach

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.vouchers.index'))
                <a href="{{ route('facility.accounting.vouchers.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.vouchers.*') ? 'active' : '' }}">
                    <i class="fas fa-receipt"></i>
                    <span>{{ __('سندات القبض والصرف') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.reconciliations.index'))
                <a href="{{ route('facility.accounting.reconciliations.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.reconciliations.*') ? 'active' : '' }}">
                    <i class="fas fa-building-columns"></i>
                    <span>{{ __('التسوية البنكية') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.vat'))
                <a href="{{ route('facility.accounting.vat') }}" class="nav-link {{ request()->routeIs('facility.accounting.vat*') ? 'active' : '' }}">
                    <i class="fas fa-percent"></i>
                    <span>{{ __('إقرار ضريبة القيمة المضافة') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.zakat.index'))
                <a href="{{ route('facility.accounting.zakat.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.zakat.*') ? 'active' : '' }}">
                    <i class="fas fa-hand-holding-heart"></i>
                    <span>{{ __('إقرار الزكاة') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.foreign-payments.index'))
                <a href="{{ route('facility.accounting.foreign-payments.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.foreign-payments.*') ? 'active' : '' }}">
                    <i class="fas fa-globe"></i>
                    <span>{{ __('ضريبة الاستقطاع والاستيراد') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.financial.dashboard'))
                <a href="{{ route('facility.financial.dashboard') }}" class="nav-link {{ request()->routeIs('facility.financial.*') ? 'active' : '' }}">
                    <i class="fas fa-coins"></i>
                    <span>{{ __('الملخص المالي') }}</span>
                </a>
                @endif
                @include('layouts.partials.sidebar-group-close')

                @include('layouts.partials.sidebar-group-open', $facilityGroup('reports'))

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.dashboard'))
                <a href="{{ route('facility.accounting.dashboard') }}" class="nav-link {{ request()->routeIs('facility.accounting.*') && !request()->routeIs('facility.accounting.vouchers.*', 'facility.accounting.reconciliations.*', 'facility.accounting.vat*', 'facility.accounting.zakat.*', 'facility.accounting.foreign-payments.*', 'facility.accounting.cost-centers.*', 'facility.accounting.revenue-recognition.*', 'facility.accounting.reports.cash-forecast', 'facility.accounting.reports.consolidated') ? 'active' : '' }}">
                    <i class="fas fa-calculator"></i>
                    <span>{{ __('facility.accounting.title') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.cost-centers.index'))
                <a href="{{ route('facility.accounting.cost-centers.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.cost-centers.*') ? 'active' : '' }}">
                    <i class="fas fa-sitemap"></i>
                    <span>{{ __('مراكز التكلفة والفروع') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.accounting.reports.cash-forecast'))
                <a href="{{ route('facility.accounting.reports.cash-forecast') }}" class="nav-link {{ request()->routeIs('facility.accounting.reports.cash-forecast') ? 'active' : '' }}">
                    <i class="fas fa-water"></i>
                    <span>{{ __('التدفق النقدي المتوقع') }}</span>
                </a>
                @endif

                @if($facility?->isContractor() && \App\Support\FacilityAccess::canOpen('facility.accounting.revenue-recognition.index'))
                <a href="{{ route('facility.accounting.revenue-recognition.index') }}" class="nav-link {{ request()->routeIs('facility.accounting.revenue-recognition.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-line"></i>
                    <span>{{ __('الاعتراف بالإيراد') }}</span>
                </a>
                @endif

                @if(auth()->check() && \App\Models\Facility::where('owner_user_id', auth()->id())->count() > 1)
                <a href="{{ route('facility.accounting.reports.consolidated') }}" class="nav-link {{ request()->routeIs('facility.accounting.reports.consolidated') ? 'active' : '' }}">
                    <i class="fas fa-layer-group"></i>
                    <span>{{ __('التقارير الموحدة للشركات') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.reports'))
                <a href="{{ route('facility.reports') }}" class="nav-link {{ request()->routeIs('facility.reports*') ? 'active' : '' }}">
                    <i class="fas fa-chart-bar"></i>
                    <span>{{ __('التقارير التنفيذية') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.statistics'))
                <a href="{{ route('facility.statistics') }}" class="nav-link {{ request()->routeIs('facility.statistics') ? 'active' : '' }}">
                    <i class="fas fa-chart-pie"></i>
                    <span>{{ __('facility.sidebar.statistics') }}</span>
                </a>
                @endif
                @include('layouts.partials.sidebar-group-close')

                @if($facility?->facilityCategory?->isContracting() ?? true)
                    @include('layouts.partials.sidebar-group-open', $facilityGroup('hr'))

                    @if(\App\Support\FacilityAccess::canOpen('facility.hr.employees.index'))
                    <a href="{{ route('facility.hr.employees.index') }}" class="nav-link {{ request()->routeIs('facility.hr.employees.*') ? 'active' : '' }}">
                        <i class="fas fa-id-card"></i>
                        <span>{{ __('الموظفون') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.hr.attendance'))
                    <a href="{{ route('facility.hr.attendance') }}" class="nav-link {{ request()->routeIs('facility.hr.attendance*') ? 'active' : '' }}">
                        <i class="fas fa-calendar-check"></i>
                        <span>{{ __('الحضور اليومي') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.hr.payroll.index'))
                    <a href="{{ route('facility.hr.payroll.index') }}" class="nav-link {{ request()->routeIs('facility.hr.payroll.*') ? 'active' : '' }}">
                        <i class="fas fa-money-check-dollar"></i>
                        <span>{{ __('مسير الرواتب') }}</span>
                    </a>
                    @endif
                    @include('layouts.partials.sidebar-group-close')
                @endif

                @if($facility?->hasActivity('manufacturing'))
                    @include('layouts.partials.sidebar-group-open', $facilityGroup('manufacturing'))

                    @if(\App\Support\FacilityAccess::canOpen('facility.samples.index'))
                    <a href="{{ route('facility.samples.index') }}" class="nav-link {{ request()->routeIs('facility.samples.*') ? 'active' : '' }}">
                        <i class="fas fa-vial"></i>
                        <span>{{ __('طلبات العينات') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.workorders.index'))
                    <a href="{{ route('facility.workorders.index') }}" class="nav-link {{ request()->routeIs('facility.workorders.*') ? 'active' : '' }}">
                        <i class="fas fa-industry"></i>
                        <span>{{ __('أوامر العمل') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.deliveries.index'))
                    <a href="{{ route('facility.deliveries.index') }}" class="nav-link {{ request()->routeIs('facility.deliveries.*') ? 'active' : '' }}">
                        <i class="fas fa-truck"></i>
                        <span>{{ __('إذونات التسليم') }}</span>
                    </a>
                    @endif

                    @if(\App\Support\FacilityAccess::canOpen('facility.installations.index'))
                    <a href="{{ route('facility.installations.index') }}" class="nav-link {{ request()->routeIs('facility.installations.*') ? 'active' : '' }}">
                        <i class="fas fa-screwdriver-wrench"></i>
                        <span>{{ __('أوامر التركيب') }}</span>
                    </a>
                    @endif
                    @include('layouts.partials.sidebar-group-close')
                @endif

                @include('layouts.partials.sidebar-group-open', $facilityGroup('administration'))

                @unless($facility?->facilityCategory?->isContracting() ?? true)
                    @if(\App\Support\FacilityAccess::canOpen('facility.tasks.index'))
                    <a href="{{ route('facility.tasks.index') }}" class="nav-link {{ request()->routeIs('facility.tasks.*') ? 'active' : '' }}">
                        <i class="fas fa-list-check"></i>
                        <span>{{ __('facility.tasks.title') }}</span>
                    </a>
                    @endif
                @endunless

                @if(\App\Support\FacilityAccess::canOpen('facility.users.index'))
                <a href="{{ route('facility.users.index') }}" class="nav-link {{ request()->routeIs('facility.users.*') && !request()->routeIs('facility.users.employee-dashboard') ? 'active' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>{{ __('facility.users.title') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.roles.index'))
                <a href="{{ route('facility.roles.index') }}" class="nav-link {{ request()->routeIs('facility.roles.*') ? 'active' : '' }}">
                    <i class="fas fa-user-shield"></i>
                    <span>{{ __('الأدوار والصلاحيات') }}</span>
                </a>
                @endif

                <?php
                    $apUser = auth()->user();
                    $apFacilityId = $apUser ? \App\Support\FacilityAccess::facilityFor($apUser)?->id : null;
                    $apAll = $apFacilityId ? \App\Models\Approval::where('facility_id', $apFacilityId)->whereIn('type', array_keys(\App\Support\ApprovalChain::TYPES)) : null;
                    $apCount = $apAll ? (clone $apAll)->where('status', 'pending')->get()->filter(fn ($a) => \App\Support\ApprovalChain::canDecide($apUser, $a))->count() : 0;
                    // Shown to the owner, and to members who have something waiting or asked for something
                    $apShow = $apAll && (\App\Support\FacilityAccess::isOwnerLevel($apUser) || $apCount > 0 || (clone $apAll)->where('requested_by', $apUser->id)->exists());
                ?>
                @if($apShow)
                <a href="{{ route('facility.approval-requests.index') }}" class="nav-link {{ request()->routeIs('facility.approval-requests.*') ? 'active' : '' }}">
                    <i class="fas fa-scale-balanced"></i>
                    <span>{{ __('طلبات الموافقة') }}</span>
                    @if($apCount > 0)<span class="badge rounded-pill tone-solid ms-auto">{{ $apCount }}</span>@endif
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.audit.index'))
                <a href="{{ route('facility.audit.index') }}" class="nav-link {{ request()->routeIs('facility.audit.*') ? 'active' : '' }}">
                    <i class="fas fa-clock-rotate-left"></i>
                    <span>{{ __('سجل التدقيق') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.activities.index'))
                <a href="{{ route('facility.activities.index') }}" class="nav-link {{ request()->routeIs('facility.activities.*') ? 'active' : '' }}">
                    <i class="fas fa-puzzle-piece"></i>
                    <span>{{ __('أنشطة الشركة') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.attributes.index'))
                <a href="{{ route('facility.attributes.index') }}" class="nav-link {{ request()->routeIs('facility.attributes.*') ? 'active' : '' }}">
                    <i class="fas fa-sliders"></i>
                    <span>{{ __('حقول مخصصة') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.node-levels.index'))
                <a href="{{ route('facility.node-levels.index') }}" class="nav-link {{ request()->routeIs('facility.node-levels.*') ? 'active' : '' }}">
                    <i class="fas fa-sitemap"></i>
                    <span>{{ __('مستويات المشاريع') }}</span>
                </a>
                @endif

                @if(!($facility?->isContractor()))
                    @if(\App\Support\FacilityAccess::canOpen('facility.appointments.index'))
                    <a href="{{ route('facility.appointments.index') }}" class="nav-link {{ request()->routeIs('facility.appointments.*') ? 'active' : '' }}">
                        <i class="fas fa-calendar"></i>
                        <span>{{ __('facility.sidebar.appointments') }}</span>
                    </a>
                    @endif
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.smart-broker.index'))
                <a href="{{ route('facility.smart-broker.index') }}" class="nav-link {{ request()->routeIs('facility.smart-broker.*') ? 'active' : '' }}">
                    <i class="fas fa-robot"></i>
                    <span>{{ __('facility.sidebar.smart_broker') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.customization.edit'))
                <a href="{{ route('facility.customization.edit', $facility) }}" class="nav-link {{ request()->routeIs('facility.customization.*') ? 'active' : '' }}">
                    <i class="fas fa-palette"></i>
                    <span>{{ __('facility.sidebar.customization') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.settings'))
                <a href="{{ route('facility.settings') }}" class="nav-link {{ request()->routeIs('facility.settings') ? 'active' : '' }}">
                    <i class="fas fa-cog"></i>
                    <span>{{ __('facility.settings.title') }}</span>
                </a>
                @endif
                @if(\App\Support\FacilityAccess::canOpen('facility.data-import.index'))
                <a href="{{ route('facility.data-import.index') }}" class="nav-link {{ request()->routeIs('facility.data-import.*') ? 'active' : '' }}">
                    <i class="fas fa-file-import"></i>
                    <span>{{ __('ترحيل البيانات') }}</span>
                </a>
                @endif
                @if(config('features.facility_integrations_v1') && \App\Support\FacilityAccess::canOpen('facility.integrations.index'))
                <a href="{{ route('facility.integrations.index') }}" class="nav-link {{ request()->routeIs('facility.integrations.*') ? 'active' : '' }}">
                    <i class="fas fa-plug"></i>
                    <span>{{ __('الربط البرمجي (API)') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.group'))
                <a href="{{ route('facility.group') }}" class="nav-link {{ request()->routeIs('facility.group') ? 'active' : '' }}">
                    <i class="fas fa-layer-group"></i>
                    <span>{{ __('layout.fl_group_dashboard') }}</span>
                </a>
                @endif

                @if(\App\Support\FacilityAccess::canOpen('facility.profile'))
                <a href="{{ route('facility.profile') }}" class="nav-link {{ request()->routeIs('facility.profile') ? 'active' : '' }}">
                    <i class="fas fa-user"></i>
                    <span>{{ __('facility.sidebar.profile') }}</span>
                </a>
                @endif
                @include('layouts.partials.sidebar-group-close')
                @endif

                <div class="sidebar-foot">
                    @php($unreadNotifications = auth()->user()?->unreadNotifications()->count() ?? 0)
                    @if(\App\Support\FacilityAccess::canOpen('facility.notifications'))
                    <a href="{{ route('facility.notifications') }}" class="nav-link {{ request()->routeIs('facility.notifications*') ? 'active' : '' }}">
                        <i class="fas fa-bell"></i>
                        <span>{{ __('facility.sidebar.notifications') }}</span>
                        <span class="badge bg-danger ms-auto notif-count {{ $unreadNotifications > 0 ? '' : 'd-none' }}">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    </a>
                    @endif
                    @if(\App\Support\FacilityAccess::canOpen('facility.change-password'))
                    <a href="{{ route('facility.change-password') }}" class="nav-link {{ request()->routeIs('facility.change-password') ? 'active' : '' }}">
                        <i class="fas fa-lock"></i>
                        <span>{{ __('facility.sidebar.change_password') }}</span>
                    </a>
                    @endif
                    <form action="{{ route('logout') }}" method="POST" class="m-0 p-0">
                        @csrf
                        <button type="submit" class="nav-link w-100 text-start text-danger border-0 bg-transparent">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>{{ __('facility.sidebar.logout') }}</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    @include('facility.partials.ai-assistant')

    {{-- بحث شامل Ctrl+K --}}
    <div id="globalSearchOverlay" data-url="{{ route('facility.search') }}" class="d-none" style="position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1080">
        <div class="bg-white rounded shadow-lg mx-auto mt-5" style="max-width:560px">
            <div class="d-flex align-items-center gap-2 border-bottom px-3 py-2">
                <i class="fas fa-magnifying-glass text-muted"></i>
                <input id="globalSearchInput" type="text" class="form-control border-0 shadow-none"
                       placeholder="{{ $facility?->isContractor() ? __('layout.fl_search_contractor') : __('layout.fl_search_real_estate') }}" autocomplete="off">
                <kbd class="text-muted small">ESC</kbd>
            </div>
            <div id="globalSearchResults" class="p-2" style="max-height:340px;overflow-y:auto">
                <div class="text-muted small text-center py-4">{{ __('layout.fl_search_min_chars') }}</div>
            </div>
        </div>
    </div>

    <script>
        window.FastEntry = {user: @json(auth()->id()), text: {
            draftFound: @json(__('توجد مسودة لم ترسل من')), restore: @json(__('استرجاع المسودة')), discard: @json(__('تجاهل')),
            draftSaved: @json(__('حفظت مسودة على هذا الجهاز')), screen: @json(__('شاشة')), hint: @json(__('اكتب اسم شاشة أو رقم مستند أو اسم')), none: @json(__('لا نتائج')), searching: @json(__('جار البحث…'))
        }};
    </script>
    <script src="{{ asset('js/facility/fast-entry.js') }}?v={{ @filemtime(public_path('js/facility/fast-entry.js')) }}" defer></script>
    <script src="{{ asset('js/facility/favorites.js') }}?v={{ @filemtime(public_path('js/facility/favorites.js')) }}" defer></script>
<script>document.querySelectorAll('.sidebar-group').forEach(function (g) { if (!g.querySelector('.nav-link')) g.remove(); });</script>
<script>
// Every field gets an accessible name: its own label next to it, the column header of its table cell, or its placeholder
(function () {
    function nameFields(root) {
        root.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea').forEach(function (el) {
            if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.closest('label') || (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]'))) return;
            var text = '';
            var prev = el.previousElementSibling;
            if (prev && prev.tagName === 'LABEL' && !prev.htmlFor) text = prev.textContent;
            if (!text) {
                var cell = el.closest('td');
                var table = cell && cell.closest('table');
                if (table) {
                    var th = table.querySelectorAll('thead th')[cell.cellIndex];
                    if (th) text = th.textContent;
                }
            }
            if (!text) text = el.getAttribute('placeholder') || el.getAttribute('title') || '';
            text = text.replace(/[\s*]+/g, ' ').trim();
            if (text) el.setAttribute('aria-label', text);
        });
    }
    nameFields(document);
    new MutationObserver(function (m) { m.forEach(function (r) { r.addedNodes.forEach(function (n) { if (n.nodeType === 1) nameFields(n); }); }); })
        .observe(document.body, { childList: true, subtree: true });
})();
</script>
@endsection

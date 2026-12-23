<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'ur'], true) ? 'rtl' : 'ltr' }}" data-theme-default="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', ''))</title>

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">

    @if(in_array(app()->getLocale(), ['ar', 'ur'], true))
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    @else
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    @endif

    <link href="{{ asset('theme.css') }}?v={{ @filemtime(public_path('theme.css')) }}" rel="stylesheet">

    @vite(['resources/sass/app.scss'])

    <style>
        .navbar.sticky-top .btn-sm:not(.dropdown-menu *){display:inline-flex;align-items:center;justify-content:center;height:34px;min-width:34px;padding:0 .6rem;border-radius:.375rem;}
    </style>

    @stack('styles')
    @if(request()->routeIs('facility.*'))
        <link rel="manifest" href="{{ asset('employee.webmanifest') }}">
    @endif
</head>
<body class="bg-light">
@php
    $u = auth()->user();
    $isRtl = in_array(app()->getLocale(), ['ar', 'ur'], true);

    $rolePrefix = null;
    $routePrefix = explode('.', (string) (request()->route()?->getName() ?? ''))[0] ?? null;
    if (in_array($routePrefix, ['client', 'facility', 'admin'], true)) {
        $rolePrefix = $routePrefix;
    } elseif ($u && method_exists($u, 'hasRole')) {
        if ($u->hasRole('client')) $rolePrefix = 'client';
        elseif ($u->hasRole('facility')) $rolePrefix = 'facility';
        elseif ($u->hasRole('admin')) $rolePrefix = 'admin';
    }

    $profileRoute = null;
    if ($rolePrefix === 'client' && \Illuminate\Support\Facades\Route::has('client.profile')) $profileRoute = route('client.profile');
    elseif ($rolePrefix === 'facility' && \Illuminate\Support\Facades\Route::has('facility.profile')) $profileRoute = route('facility.profile');
    elseif ($rolePrefix === 'admin' && \Illuminate\Support\Facades\Route::has('admin.profile')) $profileRoute = route('admin.profile');

    $settingsRoute = null;
    if ($rolePrefix && \Illuminate\Support\Facades\Route::has($rolePrefix . '.settings')) $settingsRoute = route($rolePrefix . '.settings');

    $helpRoute = null;
    if ($rolePrefix === 'client' && \Illuminate\Support\Facades\Route::has('client.help')) $helpRoute = route('client.help');
    elseif ($rolePrefix === 'facility' && \Illuminate\Support\Facades\Route::has('facility.reports')) $helpRoute = route('facility.reports');
    elseif ($rolePrefix === 'admin' && \Illuminate\Support\Facades\Route::has('admin.reports')) $helpRoute = route('admin.reports');

    $notificationsRoute = null;
    if ($rolePrefix && \Illuminate\Support\Facades\Route::has($rolePrefix . '.notifications')) $notificationsRoute = route($rolePrefix . '.notifications');

    $unreadCount = 0;
    $latestNotifications = collect();
    if ($u && method_exists($u, 'unreadNotifications')) {
        $unreadCount = (int) $u->unreadNotifications()->count();
        $latestNotifications = $u->unreadNotifications()->latest()->limit(5)->get();
    }
@endphp

<nav class="navbar navbar-dark bg-dark sticky-top">
    <div class="container-fluid">
        <button class="btn btn-sm btn-outline-light d-lg-none me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#dashSidebar" aria-controls="dashSidebar">
            <i class="fas fa-bars"></i>
        </button>

        <div class="d-flex align-items-center gap-2">

            @if(!empty($panelRoutes['search_global']))
                <button class="btn btn-sm btn-outline-light d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="modal" data-bs-target="#globalSearchModal" aria-label="{{ __('layout.dashboard_nav.search') }}">
                    <i class="fas fa-magnifying-glass"></i>
                    <span class="d-none d-lg-inline">{{ __('layout.dashboard_nav.search') }}</span>
                    <kbd class="d-none d-lg-inline" style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.3);font-size:.65rem;">Ctrl K</kbd>
                </button>
            @elseif($rolePrefix === 'facility')
                {{-- بحث المنشأة الشامل: الزر يفتح الـ overlay عبر fast-entry.js --}}
                <button id="globalSearchBtn" class="btn btn-sm btn-outline-light d-inline-flex align-items-center gap-2" type="button" aria-label="{{ __('layout.dashboard_nav.search') }}">
                    <i class="fas fa-magnifying-glass"></i>
                    <span class="d-none d-lg-inline">{{ __('layout.dashboard_nav.search') }}</span>
                    <kbd class="d-none d-lg-inline" style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.3);font-size:.65rem;">Ctrl K</kbd>
                </button>
            @endif

            @if($rolePrefix === 'admin')
                <div class="dropdown d-none d-md-block">
                    <button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('layout.dashboard_nav.quick_create') }}">
                        <i class="fas fa-plus"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <a class="dropdown-item" href="{{ route('admin.users.create') }}"><i class="fas fa-user-plus me-2"></i>{{ __('admin.users.create') }}</a>
                        <a class="dropdown-item" href="{{ route('admin.facilities.create') }}"><i class="fas fa-building me-2"></i>{{ __('admin.facilities.create') }}</a>
                        @if(\Illuminate\Support\Facades\Route::has('admin.products.create'))
                            <a class="dropdown-item" href="{{ route('admin.products.create') }}"><i class="fas fa-box me-2"></i>{{ __('admin.products.create') }}</a>
                        @endif
                        <a class="dropdown-item" href="{{ route('admin.bookings.create') }}"><i class="fas fa-calendar-plus me-2"></i>{{ __('admin.bookings.create') }}</a>
                        <a class="dropdown-item" href="{{ route('admin.contracts.create') }}"><i class="fas fa-file-contract me-2"></i>{{ __('admin.contracts.create') }}</a>
                    </div>
                </div>
            @elseif($rolePrefix === 'facility')
                @php
                    $quickFacility = auth()->user()?->facilities?->first();
                    // Contracting items where the company runs projects (a holding may do both), property items
                    // for real-estate companies; each one only if the user's role may open it
                    $quickItems = [];
                    if ($quickFacility && \App\Support\ContractingLedger::isContractor($quickFacility->id)) {
                        $quickItems[] = ['facility.execution-requests.create', 'fa-gavel', __('طلب تنفيذ')];
                        $quickItems[] = ['facility.quotes.create', 'fa-file-invoice', __('عرض سعر')];
                        $quickItems[] = ['facility.procurement.create', 'fa-shopping-cart', __('أمر شراء')];
                        $quickItems[] = ['facility.tasks.create', 'fa-tasks', __('مهمة')];
                        $quickItems[] = ['facility.visits.index', 'fa-map-marker-alt', __('زيارة موقع')];
                        $quickItems[] = ['facility.hr.attendance', 'fa-calendar-check', __('تسجيل الحضور')];
                        $quickItems[] = ['facility.hr.employees.create', 'fa-id-card', __('موظف جديد')];
                    }
                    if ($quickFacility && !$quickFacility->isContractor()) {
                        $quickItems[] = ['facility.products.create', 'fa-box', __('facility.sidebar.products')];
                        $quickItems[] = ['facility.leads.create', 'fa-user-plus', __('facility.sidebar.leads')];
                        $quickItems[] = ['facility.bookings.create', 'fa-calendar-check', __('facility.sidebar.bookings')];
                        $quickItems[] = ['facility.tenants.create', 'fa-user-check', __('facility.sidebar.tenants')];
                    }
                    $quickItems = collect($quickItems)->unique(0)
                        ->filter(fn ($i) => \Illuminate\Support\Facades\Route::has($i[0]) && \App\Support\FacilityAccess::canOpen($i[0]))->values();
                @endphp
                @if($quickItems->isNotEmpty())
                <div class="dropdown d-none d-md-block">
                    <button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('layout.dashboard_nav.quick_create') }}">
                        <i class="fas fa-plus"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        @foreach($quickItems as [$qRoute, $qIcon, $qLabel])
                            <a class="dropdown-item" href="{{ route($qRoute) }}"><i class="fas {{ $qIcon }} me-2"></i>{{ $qLabel }}</a>
                        @endforeach
                    </div>
                </div>
                @endif
            @endif

            @if(\Illuminate\Support\Facades\Route::has('public.home'))
                <a href="{{ route('public.home') }}" class="btn btn-sm btn-outline-light d-none d-md-inline-flex">
                    <i class="fas fa-globe me-2"></i>
                    <span class="d-none d-lg-inline">{{ __('layout.dashboard_nav.visit_site') }}</span>
                </a>
            @endif

            @if(\Illuminate\Support\Facades\Route::has('language.switch'))
                @php
                    $languageSwitcher = \App\Helpers\LanguageHelper::getLanguageSwitcherData();
                    $currentLanguage = \App\Helpers\LanguageHelper::getCurrentLanguage();
                @endphp
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-language me-2"></i>
                        <span class="d-none d-md-inline">{{ strtoupper($currentLanguage) }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        @foreach($languageSwitcher as $lang)
                            <a class="dropdown-item {{ $lang['code'] === $currentLanguage ? 'active' : '' }}" href="{{ route('language.switch', ['language' => $lang['code']]) }}">
                                <span class="me-2">{{ $lang['flag'] ?? '' }}</span>
                                <span>{{ $lang['native'] ?? strtoupper($lang['code']) }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <button class="btn btn-sm btn-outline-light" type="button" data-theme-toggle aria-label="{{ __('تبديل المظهر') }}">
                <i class="fas fa-moon"></i>
            </button>

            @if($helpRoute)
                <a href="{{ $helpRoute }}" class="btn btn-sm btn-outline-light d-none d-md-inline-flex">
                    <i class="fas fa-circle-question me-2"></i>
                    <span class="d-none d-lg-inline">{{ __('layout.dashboard_nav.help') }}</span>
                </a>
            @endif

            @if($notificationsRoute)
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-light position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-bell"></i>
                        <span class="position-absolute badge rounded-pill bg-danger text-white notif-count {{ $unreadCount > 0 ? '' : 'd-none' }}" style="top: -7px; inset-inline-end: -7px; font-size: .65rem; line-height: 1; padding: .25em .45em; background-color: #dc3545 !important; color: #fff !important;">
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" style="min-width: 340px;">
                        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                            <strong>{{ __('layout.dashboard_nav.notifications') }}</strong>
                            @if($unreadCount > 0)
                                <form method="POST" action="{{ $notificationsRoute }}/mark-all-read" class="m-0">
                                    @csrf
                                    <button class="btn btn-sm btn-link p-0" type="submit">{{ __('layout.dashboard_nav.mark_all_read') }}</button>
                                </form>
                            @endif
                        </div>
                        <div class="list-group list-group-flush" style="max-height: 320px; overflow:auto;">
                            @forelse($latestNotifications as $n)
                                <a class="list-group-item list-group-item-action" href="{{ data_get($n->data, 'action_url') ?: data_get($n->data, 'url') ?: $notificationsRoute }}">
                                    <div class="small text-muted">{{ $n->created_at?->diffForHumans() }}</div>
                                    <div>{{ data_get($n->data, 'message', __('layout.dashboard_nav.new_notification')) }}</div>
                                </a>
                            @empty
                                <div class="px-3 py-3 text-muted">{{ __('layout.dashboard_nav.no_notifications') }}</div>
                            @endforelse
                        </div>
                        <div class="px-3 py-2 border-top">
                            <a href="{{ $notificationsRoute }}" class="btn btn-sm btn-outline-secondary w-100">{{ __('layout.dashboard_nav.view_all') }}</a>
                        </div>
                    </div>
                </div>
            @endif

            <div class="dropdown">
                <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-user-circle me-2"></i>
                    <span class="d-none d-md-inline">{{ $u?->name ?? __('layout.dashboard_nav.account') }}</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    @if($profileRoute)
                        <a class="dropdown-item" href="{{ $profileRoute }}">
                            <i class="fas fa-user me-2"></i>{{ __('layout.user_menu.profile') }}
                        </a>
                    @endif
                    @if($settingsRoute)
                        <a class="dropdown-item" href="{{ $settingsRoute }}">
                            <i class="fas fa-gear me-2"></i>{{ __('layout.user_menu.settings') }}
                        </a>
                    @endif
                    @if(\Illuminate\Support\Facades\Route::has('referrals.index'))
                        <a class="dropdown-item" href="{{ route('referrals.index') }}">
                            <i class="fas fa-user-plus me-2"></i>{{ __('إحالاتي') }}
                        </a>
                    @endif
                    <div class="dropdown-divider"></div>
                    <form method="POST" action="{{ route('logout') }}" class="px-3 py-1">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary w-100">{{ __('client.navigation.logout') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <a class="navbar-brand fw-bold d-inline-flex align-items-center p-1" href="{{ \Illuminate\Support\Facades\Route::has('public.home') ? route('public.home') : '#' }}">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width:42px;height:42px;background:#fff;">
                <img src="{{ asset('images/madar-negotiation-icon.svg') }}" alt="{{ __('مدار التفاوض') }}" class="brand-logo" style="width:30px;height:30px">
            </span>
        </a>
    </div>
</nav>

<div class="container-fluid px-0 dash-shell" id="dashShell" data-sidebar-collapsed="0">
    <div class="row g-0 dash-main">
        <div class="col-lg-auto p-0 d-none d-lg-block {{ $isRtl ? 'order-lg-2' : 'order-lg-1' }}">
            <div class="bg-white {{ $isRtl ? 'border-start' : 'border-end' }} dash-sidebar dash-sidebar-inner">
                <div class="p-3 border-bottom">
                    <div class="d-flex align-items-center {{ $isRtl ? 'justify-content-end' : 'justify-content-start' }}">
                        <button class="btn btn-outline-secondary btn-sm d-none d-lg-inline-flex align-items-center" type="button" id="sidebarCollapseToggle" aria-label="{{ __('إظهار القائمة الجانبية أو إخفاؤها') }}">
                            <i class="fas fa-bars" id="sidebarCollapseIcon"></i>
                        </button>
                    </div>
                    <div class="text-muted small mt-2 text-center">@yield('sidebar_subtitle')</div>
                </div>

                <div class="p-0">
            @yield('sidebar')
        </div>
            </div>
        </div>

        <div class="col py-4 px-3 dash-content {{ $isRtl ? 'order-lg-1' : 'order-lg-2' }}">
            @php
                $breadcrumbs = [];
                $currentRouteName = request()->route()?->getName() ?? '';
                $panelHome = match($rolePrefix) {
                    'admin' => [__('admin.dashboard.title'), 'admin.dashboard'],
                    'facility' => [__('facility.dashboard.title'), 'facility.dashboard'],
                    'client' => [__('client.navigation.dashboard'), 'client.dashboard'],
                    default => null,
                };
                $dashboardRoutes = ['admin.dashboard', 'facility.dashboard', 'facility.index', 'facility.home-v2', 'client.dashboard'];
                if ($panelHome && !in_array($currentRouteName, $dashboardRoutes, true) && str_starts_with($currentRouteName, $rolePrefix . '.')) {
                    $section = str_replace('-', '_', explode('.', $currentRouteName)[1] ?? '');
                    $sectionLabel = null;
                    foreach (["{$rolePrefix}.{$section}.title", "{$rolePrefix}.sidebar.{$section}", "{$rolePrefix}.navigation.{$section}", "{$rolePrefix}.sidebar.groups.{$section}"] as $labelKey) {
                        $translated = __($labelKey);
                        if ($translated !== $labelKey) {
                            $sectionLabel = $translated;
                            break;
                        }
                    }
                    // No translated section name: use the page title, never the raw route slug (e.g. "Ai_providers")
                    $sectionLabel ??= trim(strip_tags($__env->yieldContent('title'))) ?: null;
                    if ($sectionLabel) {
                        $breadcrumbs[] = ['label' => $panelHome[0], 'url' => route($panelHome[1])];
                        $breadcrumbs[] = ['label' => $sectionLabel, 'url' => null];
                    }
                }
            @endphp
            @if(count($breadcrumbs) > 1)
                <nav aria-label="breadcrumb" class="mb-3">
                    <ol class="breadcrumb small mb-0">
                        @foreach($breadcrumbs as $crumb)
                            @if($crumb['url'])
                                <li class="breadcrumb-item"><a href="{{ $crumb['url'] }}" class="text-decoration-none">{{ $crumb['label'] }}</a></li>
                            @else
                                <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
                            @endif
                        @endforeach
                    </ol>
                </nav>
            @endif
            @if(session('success'))
                <div class="alert alert-success" data-layout-flash>{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger" data-layout-flash>{{ session('error') }}</div>
            @endif
            @if(session('warning'))
                <div class="alert alert-warning" data-layout-flash>{{ session('warning') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-page-guide />
            @yield('content')
        </div>
    </div>
</div>

<div class="offcanvas {{ $isRtl ? 'offcanvas-end' : 'offcanvas-start' }}" tabindex="-1" id="dashSidebar" aria-labelledby="dashSidebarLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="dashSidebarLabel">@yield('panel_title', __('client.navigation.dashboard'))</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0">
            @yield('sidebar')
        </div>
</div>

<script>
    (function () {
        var KEY = 'sbOpen:' + @json($rolePrefix ?: 'panel');
        var asides = document.querySelectorAll('aside.sb-nav');
        if (!asides.length) return;
        var saved = null;
        try { saved = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) {}

        function setOpen(box, open) {
            box.classList.toggle('is-open', open);
            var btn = box.querySelector(':scope > [data-sb-toggle]');
            if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        asides.forEach(function (aside) {
            aside.querySelectorAll('.sb-collapsible').forEach(function (box) {
                var hasActive = !!box.querySelector('.nav-link.active:not([data-sb-toggle])');
                box.classList.toggle('has-active', hasActive);
                var count = box.querySelector(':scope > [data-sb-toggle] .sidebar-group-count');
                if (count) count.textContent = box.querySelectorAll('.sidebar-group-items a.nav-link').length;
                var isGroup = box.classList.contains('sidebar-group');
                box.classList.add('no-anim');
                setOpen(box, hasActive || (saved ? saved.indexOf(box.dataset.sbKey) !== -1 : isGroup));
            });
        });
        requestAnimationFrame(function () {
            document.querySelectorAll('aside.sb-nav .no-anim').forEach(function (b) { b.classList.remove('no-anim'); });
        });

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('aside.sb-nav [data-sb-toggle]');
            if (!btn) return;
            var box = btn.closest('.sb-collapsible');
            setOpen(box, !box.classList.contains('is-open'));
            var open = [];
            btn.closest('aside.sb-nav').querySelectorAll('.sb-collapsible.is-open').forEach(function (b) { open.push(b.dataset.sbKey); });
            try { localStorage.setItem(KEY, JSON.stringify(open)); } catch (e) {}
        });
    })();
</script>

@if(!empty($panelRoutes['search_global']))
<div class="modal fade" id="globalSearchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="margin-top:8vh;max-width:560px;">
        <div class="modal-content">
            <div class="modal-body p-3">
                <div class="input-group mb-2">
                    <span class="input-group-text bg-transparent"><i class="fas fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" id="globalSearchInput" placeholder="{{ __('layout.dashboard_nav.search_placeholder') }}" autocomplete="off">
                </div>
                <div id="globalSearchResults" class="list-group list-group-flush"></div>
                <div id="globalSearchEmpty" class="text-muted small text-center py-3" style="display:none;">{{ __('layout.dashboard_nav.search_no_results') }}</div>
            </div>
        </div>
    </div>
</div>
@endif

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
@auth
<script>
(function () {
    var url = @json(route('dashboard.notifications.count'));
    if (document.getElementById('employee-live-alert') || @json(request()->routeIs('facility.*'))) return;
    function refresh() {
        fetch(url, {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var n = parseInt(d.count, 10) || 0;
                document.querySelectorAll('.notif-count').forEach(function (el) {
                    if (n > 0) {
                        el.textContent = n > 99 ? '99+' : n;
                        el.classList.remove('d-none');
                    } else {
                        el.classList.add('d-none');
                    }
                });
            })
            .catch(function () {});
    }
    setInterval(refresh, 30000);
})();
</script>
@endauth
@if(!empty($panelRoutes['search_global']))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('globalSearchModal');
    var input = document.getElementById('globalSearchInput');
    var list = document.getElementById('globalSearchResults');
    var empty = document.getElementById('globalSearchEmpty');
    if (!modalEl || !input || !list) return;

    var icons = {user:'fa-user', facility:'fa-building', product:'fa-box', booking:'fa-calendar-check'};
    var timer = null;
    var searchUrl = @json($panelRoutes['search_global']);
    var modal = function(){ return bootstrap.Modal.getOrCreateInstance(modalEl); };

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            modal().show();
        }
    });
    modalEl.addEventListener('shown.bs.modal', function () { input.focus(); });

    function render(results) {
        list.innerHTML = '';
        empty.style.display = results.length ? 'none' : 'block';
        results.forEach(function (r) {
            var a = document.createElement('a');
            a.href = r.url;
            a.className = 'list-group-item list-group-item-action d-flex align-items-center gap-2';
            var icon = document.createElement('i');
            icon.className = 'fas ' + (icons[r.type] || 'fa-circle') + ' text-muted';
            var body = document.createElement('div');
            body.className = 'flex-grow-1';
            var title = document.createElement('div');
            title.className = 'fw-semibold';
            title.textContent = r.title || '';
            var subtitle = document.createElement('div');
            subtitle.className = 'small text-muted';
            subtitle.textContent = r.subtitle || '';
            body.appendChild(title);
            body.appendChild(subtitle);
            a.appendChild(icon);
            a.appendChild(body);
            list.appendChild(a);
        });
    }

    function search() {
        var q = input.value.trim();
        if (q.length < 2) { list.innerHTML = ''; empty.style.display = 'none'; return; }
        fetch(searchUrl + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) { render(d.results || []); })
            .catch(function () {});
    }

    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 250); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            var first = list.querySelector('a');
            if (first) { e.preventDefault(); window.location.href = first.href; }
        }
    });
});
</script>
@endif
<script>
    (function () {
        const shell = document.getElementById('dashShell');
        const btn = document.getElementById('sidebarCollapseToggle');
        const icon = document.getElementById('sidebarCollapseIcon');

        if (!shell || !btn || !icon) return;

        function applyCollapsed(collapsed) {
            shell.setAttribute('data-sidebar-collapsed', collapsed ? '1' : '0');
            try { localStorage.setItem('dashSidebarCollapsed', collapsed ? '1' : '0'); } catch (e) {}
        }

        let initial = false;
        try { initial = localStorage.getItem('dashSidebarCollapsed') === '1'; } catch (e) {}
        applyCollapsed(initial);

        btn.addEventListener('click', function () {
            const isCollapsed = shell.getAttribute('data-sidebar-collapsed') === '1';
            applyCollapsed(!isCollapsed);
        });
    })();
</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="{{ asset('theme.js') }}?v={{ @filemtime(public_path('theme.js')) }}"></script>
<script>
// Some admin pages call DataTables/Select2, which this layout does not load.
// A no-op fallback keeps the rest of each page's script (filters, buttons) running.
if (window.jQuery) {
    if (!jQuery.fn.DataTable) {
        jQuery.fn.DataTable = function () {
            const api = { columns() { return api; }, column() { return api; }, search() { return api; }, draw() { return api; }, on() { return api; }, order() { return api; } };
            return api;
        };
    }
    if (!jQuery.fn.select2) {
        jQuery.fn.select2 = function () { return this; };
    }
    // Some pages print the same success/error message themselves: keep theirs and drop the layout copy, so it shows once
    document.querySelectorAll('[data-layout-flash]').forEach(function (flash) {
        var text = flash.textContent.trim();
        var dup = Array.prototype.some.call(document.querySelectorAll('.alert, [role="alert"], div, p'), function (el) {
            return el !== flash && !flash.contains(el) && !el.contains(flash) && el.textContent.trim() === text;
        });
        if (dup) flash.remove();
    });
    // Summernote (rich-text editor) is not loaded either; the textarea stays a normal text box
    if (!jQuery.fn.summernote) {
        jQuery.fn.summernote = function () { return this; };
    }
}
</script>
@include('partials.form-assist')
@stack('scripts')
@include('facility.partials.live-notifications')
</body>
</html>

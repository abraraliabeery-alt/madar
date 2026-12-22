<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $facility->name }}{{ $facility->description ? ' | ' . \Illuminate\Support\Str::limit($facility->description, 50) : '' }}</title>
    <link rel="canonical" href="{{ url()->current() }}">

    <!-- SEO Meta Tags -->
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($facility->meta_description ?: ($facility->description ?? 'منشأة تقدم خدمات المقاولات والتنفيذ باحترافية.'), 160) }}">
    <meta name="keywords" content="{{ $facility->meta_keywords ?: ('مقاولات, تنفيذ, مشاريع, ' . $facility->name) }}">
    <meta name="author" content="{{ $facility->name }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{{ $facility->name }}">
    <meta property="og:description" content="{{ $facility->description ?? 'منشأة مقاولات وتنفيذ' }}">
    <meta property="og:image" content="{{ $facility->logo_url ?? asset('images/madar-negotiation-logo.svg') }}">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}">
    <meta name="theme-color" content="{{ $facility->primary_color ?? '#126b61' }}">

    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="{{ url()->current() }}">
    <meta property="twitter:title" content="{{ $facility->name }}">
    <meta property="twitter:description" content="{{ $facility->description ?? 'منشأة مقاولات وتنفيذ' }}">
    <meta property="twitter:image" content="{{ $facility->logo_url ?? asset('images/madar-negotiation-logo.svg') }}">

    <!-- Favicon -->
    <link rel="icon" href="{{ $facility->logo_url ?? asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ $facility->logo_url ?? asset('favicon.ico') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Inter:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Roboto:ital,wght@0,100;0,300;0,400;0,500;0,700;0,900;1,100;1,300;1,400;1,500;1,700;1,900&family=Open+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,300;1,400;1,500;1,600;1,700;1,800&family=Lato:ital,wght@0,100;0,300;0,400;0,700;0,900;1,100;1,300;1,400;1,700;1,900&family=Tajawal:wght@200;300;400;500;600;700;800;900&family=Cairo:wght@200;300;400;500;600;700;800;900&family=Almarai:wght@300;400;700;800&family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&family=Readex+Pro:wght@300;400;500;600;700&family=El+Messiri:wght@400;500;600;700&display=swap" rel="stylesheet" />

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Custom Styles -->
    <style>
        :root {
            @php
                $customization = $facility->customization ?? [];
                $primaryColor = $customization['colors']['primary'] ?? '#3b82f6';
                $secondaryColor = $customization['colors']['secondary'] ?? '#64748b';
                $accentColor = $customization['colors']['accent'] ?? '#f59e0b';
                $backgroundColor = $customization['colors']['background'] ?? '#ffffff';
                $textColor = $customization['colors']['text'] ?? '#1f2937';
                $secondaryTextColor = $customization['colors']['secondary_text'] ?? '#6b7280';
            @endphp

            --primary-color: {{ $primaryColor }};
            --secondary-color: {{ $secondaryColor }};
            --accent-color: {{ $accentColor }};
            --background-color: {{ $backgroundColor }};
            --text-color: {{ $textColor }};
            --secondary-text-color: {{ $secondaryTextColor }};
            --font-family: {!! $facility->getFontFamilyValue($customization['typography']['font_family'] ?? 'default') !!};

            /* Generate color variations */
            --primary-50: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 90) }};
            --primary-100: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 80) }};
            --primary-200: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 60) }};
            --primary-300: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 40) }};
            --primary-400: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 20) }};
            --primary-500: {{ $primaryColor }};
            --primary-600: {{ $primaryColor }};
            --primary-700: {{ \App\Helpers\FacilityHelper::darkenColor($primaryColor, 20) }};
            --primary-800: {{ \App\Helpers\FacilityHelper::darkenColor($primaryColor, 40) }};
            --primary-900: {{ \App\Helpers\FacilityHelper::darkenColor($primaryColor, 60) }};

            /* Contextual colors that adapt to the facility's color scheme */
            --surface-color: {{ $backgroundColor }};
            --surface-alt-color: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 95) }};
            --border-color: {{ \App\Helpers\FacilityHelper::lightenColor($primaryColor, 85) }};
            --muted-text-color: {{ $secondaryTextColor }};
            --heading-text-color: {{ $textColor }};
        }

        /* Dynamic color classes that replace hardcoded Tailwind classes */
        .text-primary { color: var(--primary-color); }
        .text-primary-600 { color: var(--primary-color); }
        .text-primary-700 { color: var(--primary-700); }
        .bg-primary-600 { background-color: var(--primary-color); }
        .bg-primary-700 { background-color: var(--primary-color); }
        .bg-primary-800 { background-color: var(--primary-800); }
        .bg-primary-900 { background-color: var(--primary-900); }
        .border-primary-600 { border-color: var(--primary-color); }
        .border-primary-300 { border-color: var(--primary-300); }
        .bg-primary-50 { background-color: var(--primary-50); }
        .bg-primary-100 { background-color: var(--primary-100); }

        /* Hover states for primary colors */
        .hover\:text-primary:hover { color: var(--primary-color); }
        .hover\:text-primary-700:hover { color: var(--primary-700); }
        .hover\:bg-primary-600:hover { background-color: var(--primary-color); }
        .hover\:bg-primary-50:hover { background-color: var(--primary-50); }

        /* Accent Color Classes */
        .text-accent { color: var(--accent-color); }
        .bg-accent { background-color: var(--accent-color); }
        .border-accent { border-color: var(--accent-color); }

        /* Dynamic colors that adapt to facility's color scheme */
        .btn-light {
            background-color: rgba(255, 255, 255, 0.95) !important;
            color: var(--primary-color) !important;
            border: 2px solid transparent !important;
        }

        .btn-light:hover {
            background-color: rgba(255, 255, 255, 1) !important;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .border-light {
            border-color: rgba(255, 255, 255, 0.3) !important;
        }

        .text-light {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        .bg-light {
            background-color: rgba(255, 255, 255, 0.1) !important;
        }

        /* Navigation dynamic colors */
        .nav-text {
            color: var(--text-color) !important;
        }

        .nav-text:hover {
            color: var(--primary-color) !important;
        }

        .nav-bg {
            background-color: var(--surface-color) !important;
            opacity: 0.95;
        }

        /* Section background colors that adapt to facility's color scheme */
        .section-bg-alt {
            background-color: var(--surface-alt-color) !important;
        }

        .section-bg-white {
            background-color: var(--surface-color) !important;
        }

        .text-muted {
            color: var(--muted-text-color) !important;
            opacity: 0.7;
        }

        .text-heading {
            color: var(--heading-text-color) !important;
            font-weight: bold;
        }

        .border-dynamic {
            border-color: var(--border-color) !important;
        }

        /* Content Width Classes */
        .content-container {
            @if(($facility->content_layout ?? 'default') === 'full-width')
                max-width: 100% !important;
                padding-left: 1rem;
                padding-right: 1rem;
            @elseif(($facility->content_layout ?? 'default') === 'wide')
                max-width: 90rem !important;
            @else
                max-width: 80rem !important;
            @endif
            margin-left: auto;
            margin-right: auto;
        }

        /* Section Spacing Classes */
        .section-spacing {
            @if($facility->section_spacing === 'compact')
                padding-top: 2.5rem !important;
                padding-bottom: 2.5rem !important;
            @elseif($facility->section_spacing === 'relaxed')
                padding-top: 6rem !important;
                padding-bottom: 6rem !important;
            @elseif($facility->section_spacing === 'spacious')
                padding-top: 8rem !important;
                padding-bottom: 8rem !important;
            @else
                padding-top: 5rem !important;
                padding-bottom: 5rem !important;
            @endif
        }

        /* Product Grid Component Styling for Facility Context */
        .facility-product-grid .bg-white {
            @if(($facility->layout_style ?? 'default') === 'minimal')
                box-shadow: none !important;
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'corporate')
                border-radius: 0.25rem !important;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'classic')
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'elegant')
                box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
                border-radius: 1rem !important;
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'bold')
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
                border-radius: 0.75rem !important;
                border: 2px solid var(--primary-100);
                background: var(--surface-color);
            @endif
        }

        .facility-product-grid .bg-white:hover {
            @if(($facility->enable_animations ?? true))
                transform: translateY(-2px);
            @endif
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15) !important;
        }

        .facility-product-grid .text-primary-600 {
            color: var(--primary-color) !important;
        }

        .facility-product-grid .hover\:text-primary-600:hover {
            color: var(--primary-color) !important;
        }

        .facility-product-grid .bg-primary-600 {
            background-color: var(--primary-color) !important;
        }

        .facility-product-grid .text-gray-900 {
            color: var(--heading-text-color) !important;
        }

        .facility-product-grid .text-gray-600 {
            color: var(--muted-text-color) !important;
        }

        .facility-product-grid .text-gray-500 {
            color: var(--secondary-text-color) !important;
        }

        /* Card Design Classes */
        .facility-card, .stats-card, .contact-card, .action-card {
            @if(($facility->layout_style ?? 'default') === 'minimal')
                box-shadow: none !important;
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'corporate')
                border-radius: 0.25rem !important;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'classic')
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'elegant')
                box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
                border-radius: 1rem !important;
                border: 1px solid var(--border-color);
                background: var(--surface-color);
            @elseif(($facility->layout_style ?? 'default') === 'bold')
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
                border-radius: 0.75rem !important;
                border: 2px solid var(--primary-100);
                background: var(--surface-color);
            @endif
        }

        /* Card Style Variations */
        @if(($facility->card_style ?? 'default') === 'flat')
            .facility-card, .stats-card, .contact-card, .action-card {
                box-shadow: none !important;
                border: 1px solid var(--border-color);
                background: var(--surface-alt-color);
            }
        @elseif(($facility->card_style ?? 'default') === 'outlined')
            .facility-card, .stats-card, .contact-card, .action-card {
                box-shadow: none !important;
                border: 2px solid var(--primary-200);
                background: var(--surface-color);
            }
        @elseif(($facility->card_style ?? 'default') === 'elevated')
            .facility-card, .stats-card, .contact-card, .action-card {
                box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1) !important;
                border: none;
                background: var(--surface-color);
            }
        @endif

        html, body {
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        body {
            font-family: var(--font-family);
            color: var(--text-color);
            background-color: var(--background-color);
        }

        /* RTL Language Support */
        /* The font the company picked applies in Arabic too (its stack falls back to Tajawal for Arabic letters) */
        [dir="rtl"], [dir="rtl"] .font-sans {
            font-family: var(--font-family) !important;
        }

        /* Font Loading Optimization */
        .font-loading {
            font-display: swap;
        }

        .font-loading * {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif !important;
        }

        .font-loaded * {
            font-family: var(--font-family) !important;
        }

        /* Icon fonts must never be replaced by the text font */
        .font-loading :is(.fa, .fas, .far, .fa-solid, .fa-regular), .font-loaded :is(.fa, .fas, .far, .fa-solid, .fa-regular), :is(.fa, .fas, .far, .fa-solid, .fa-regular) { font-family: "Font Awesome 6 Free" !important; }
        .font-loading :is(.fab, .fa-brands), .font-loaded :is(.fab, .fa-brands), :is(.fab, .fa-brands) { font-family: "Font Awesome 6 Brands" !important; }

        /* Ensure proper font rendering */
        * {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            text-rendering: optimizeLegibility;
        }

        .primary-gradient {
            background: linear-gradient(135deg, var(--secondary-color), var(--primary-color));
        }

        .btn-primary {
            background: var(--primary-color) !important;
            transition: all 0.3s ease;
            @if(($facility->button_style ?? 'default') === 'square')
                border-radius: 0.375rem !important;
            @elseif(($facility->button_style ?? 'default') === 'pill')
                border-radius: 9999px !important;
            @else
                border-radius: 0.5rem !important;
            @endif
        }

        /* Additional button style overrides to ensure our custom styles take precedence */
        .btn-primary.rounded-full,
        .btn-primary.rounded-lg,
        .btn-primary.rounded-xl,
        .btn-primary.rounded-md {
            @if(($facility->button_style ?? 'default') === 'square')
                border-radius: 0.375rem !important;
            @elseif(($facility->button_style ?? 'default') === 'pill')
                border-radius: 9999px !important;
            @else
                border-radius: 0.5rem !important;
            @endif
        }

        .btn-primary:hover {
            background: var(--primary-700);
            @if(($facility->enable_animations ?? true))
                transform: translateY(-2px);
            @endif
        }

        @if(($facility->enable_animations ?? true))
        .floating-animation {
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
        }

        .fade-in {
            animation: fadeIn 1s ease-in;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @endif

        .hero-bg {
            @php
                $heroConfig = $facility->customization['hero'] ?? [];
                $hasHeroImage = ($heroConfig['background_type'] ?? '') === 'image' && !empty($heroConfig['background_value'] ?? '');
                $fallbackImage = $facility->logo_url ?? 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80';
            @endphp

            @if($hasHeroImage)
                {!! $facility->hero_background_style ?? '' !!}
            @elseif(($heroConfig['background_type'] ?? '') === 'color')
                {!! $facility->hero_background_style ?? '' !!}
            @else
                {!! $facility->hero_background_style ?? '' !!}
            @endif

            width: 100vw;
            margin-left: calc(50% - 50vw);
        }

        .hero-overlay {
            background-color: rgba(0, 0, 0, {{ ($facility->hero_overlay_opacity ?? 20) / 100 }});
        }

        /* Layout Style Variations */
        @if(($facility->layout_style ?? 'default') === 'minimal')
        .minimal-style {
            box-shadow: none !important;
            border: 1px solid var(--border-color);
        }
        @elseif(($facility->layout_style ?? 'default') === 'corporate')
        .corporate-style {
            border-radius: 0.25rem !important;
        }
        @elseif(($facility->layout_style ?? 'default') === 'classic')
        .classic-style {
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        @endif

        /* Logo Position */
        .logo-{{ $facility->logo_position ?? 'left' }} {
            @if(($facility->logo_position ?? 'left') === 'center')
                justify-content: center;
            @elseif(($facility->logo_position ?? 'left') === 'right')
                justify-content: flex-end;
            @else
                justify-content: flex-start;
            @endif
        }

        /* Navigation Styles */
        .nav-bg {
            @if(($facility->navigation_style ?? 'default') === 'transparent')
                background: rgba(255, 255, 255, 0.8) !important;
            @else
                background: rgba(255, 255, 255, 0.95) !important;
            @endif
        }

        .main-navigation {
            @if(($facility->navigation_style ?? 'default') === 'transparent')
                background: transparent !important;
                backdrop-filter: blur(15px);
                -webkit-backdrop-filter: blur(15px);
            @elseif(($facility->navigation_style ?? 'default') === 'boxed')
                background: white !important;
                margin: 1rem;
                border-radius: 1rem;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
            @elseif(($facility->navigation_style ?? 'default') === 'centered')
                background: white !important;
                text-align: center;
            @endif
        }



        /* Section Spacing */
        .section-spacing {
            @if(($facility->section_spacing ?? 'default') === 'compact')
                padding-top: 2.5rem !important;
                padding-bottom: 2.5rem !important;
            @elseif(($facility->section_spacing ?? 'default') === 'relaxed')
                padding-top: 6rem !important;
                padding-bottom: 6rem !important;
            @elseif(($facility->section_spacing ?? 'default') === 'spacious')
                padding-top: 8rem !important;
                padding-bottom: 8rem !important;
            @else
                padding-top: 5rem !important;
                padding-bottom: 5rem !important;
            @endif
        }

        /* Footer Styles */
        .footer-container {
            @if(($facility->footer_style ?? 'default') === 'minimal')
                padding: 2rem 0;
            @elseif(($facility->footer_style ?? 'default') === 'simple')
                padding: 3rem 0;
            @else
                padding: 4rem 0;
            @endif
        }

        /* Custom CSS */
        @if($facility->custom_css)
            {!! $facility->custom_css !!}
        @endif
    
        /* ---- Contracting site: section kicker, hero, projects, services, process ---- */
        .section-kicker { display:inline-block; padding:.35rem 1rem; border-radius:999px; font-size:.85rem; font-weight:700; letter-spacing:.02em; color:var(--primary-color); background:color-mix(in srgb, var(--primary-color) 10%, transparent); }
        .hero-blueprint { background-image: linear-gradient(rgba(255,255,255,.07) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.07) 1px, transparent 1px); background-size: 48px 48px; mask-image: radial-gradient(ellipse at center, #000 35%, transparent 80%); -webkit-mask-image: radial-gradient(ellipse at center, #000 35%, transparent 80%); pointer-events:none; }
        .hero-stats { background: rgba(255,255,255,.10); border:1px solid rgba(255,255,255,.18); backdrop-filter: blur(6px); }
        .project-cover { background: linear-gradient(135deg, var(--secondary-color, #1e40af), var(--primary-color, #2563eb)); background-size:cover; background-position:center; display:flex; align-items:center; justify-content:center; }
        .project-cover-icon { font-size:3.5rem; color:rgba(255,255,255,.35); transition: transform .3s; }
        .project-card:hover .project-cover-icon { transform: scale(1.1) rotate(-6deg); }
        .project-card:hover { transform: translateY(-4px); }
        .project-stage { position:absolute; inset-inline-start:1rem; bottom:1rem; padding:.3rem .8rem; border-radius:999px; font-size:.8rem; font-weight:700; background:rgba(255,255,255,.92); color:var(--primary-color); }
        .service-card { transition: transform .2s, box-shadow .2s; }
        .service-card:hover { transform: translateY(-3px); box-shadow: 0 .75rem 1.5rem color-mix(in srgb, var(--primary-color) 18%, transparent); }
        .service-icon { width:3.25rem; height:3.25rem; border-radius:1rem; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; font-size:1.35rem; color:#fff; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color, var(--primary-color))); }
        .process-steps { position:relative; list-style:none; padding:0; }
        .process-step { position:relative; padding:1.5rem 1rem; }
        .process-icon { width:4.5rem; height:4.5rem; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:1.6rem; color:var(--primary-color); background:color-mix(in srgb, var(--primary-color) 10%, #fff); border:2px solid color-mix(in srgb, var(--primary-color) 25%, transparent); }
        .process-num { position:absolute; top:1.1rem; left:50%; margin-left:1.3rem; width:1.75rem; height:1.75rem; border-radius:50%; font-size:.8rem; font-weight:800; display:inline-flex; align-items:center; justify-content:center; color:#fff; background:var(--accent-color, var(--primary-color)); }
        @media (min-width: 768px) {
            .process-steps::before { content:''; position:absolute; top:3.75rem; inset-inline:10%; border-top:2px dashed color-mix(in srgb, var(--primary-color) 30%, transparent); z-index:0; }
            .process-step > :not(.process-num) { position:relative; z-index:1; }
            .process-num { z-index:2; }
        }
    
        /* ---- Design pass 2: skyline, curve, reveal, typography rhythm ---- */
        .hero-skyline { position:absolute; inset-inline:0; bottom:40px; width:100%; height:200px; color:rgba(255,255,255,.08); pointer-events:none; }
        .hero-crane { color:rgba(255,255,255,.14); transform-origin:710px 40px; }
        .hero-curve { position:absolute; inset-inline:0; bottom:-1px; width:100%; height:70px; fill:var(--surface-alt-color, #f8fafc); pointer-events:none; }
        h1, h2 { letter-spacing:-.01em; }
        h2 + p { line-height:1.8; }
        .section-spacing { padding-top:5.5rem; padding-bottom:5.5rem; }
        .reveal { opacity:0; transform:translateY(24px); transition:opacity .7s ease, transform .7s cubic-bezier(.2,.7,.2,1); }
        .reveal.is-visible { opacity:1; transform:none; }
        .main-navigation { transition: box-shadow .25s, background-color .25s; }
        .main-navigation.is-scrolled { box-shadow:0 .5rem 1.5rem rgba(0,0,0,.08) !important; }
        @media (max-width: 640px) {
            .hero-skyline { height:120px; bottom:30px; }
            .section-spacing { padding-top:3.5rem; padding-bottom:3.5rem; }
            .service-card { flex-direction:column; text-align:center; padding:1rem !important; gap:.6rem !important; }
            .service-card p { font-size:.9rem !important; }
            .service-icon { width:2.75rem; height:2.75rem; font-size:1.1rem; }
        }
        @media (prefers-reduced-motion: reduce) { .reveal { opacity:1; transform:none; transition:none; } }
    
        /* ---- Contact polish ---- */
        html { scroll-padding-top: 5.5rem; }
        [id] { scroll-margin-top: 5.5rem; }
        .contact-icon { width:3.75rem; height:3.75rem; border-radius:1rem; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; background:color-mix(in srgb, var(--primary-color) 12%, #fff); }
        .contact-value { color: var(--text-color); opacity:.85; font-weight:500; }
        .contact-card > div:last-child { min-width:0; }
        .cta-main, .cta-outline { display:flex; align-items:center; justify-content:center; gap:.6rem; width:100%; padding:1rem; border-radius:.9rem; font-weight:700; font-size:1.1rem; text-decoration:none; transition: transform .15s, box-shadow .15s, background-color .15s; }
        .cta-main { color:#fff !important; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color, var(--primary-color))); box-shadow:0 .5rem 1.25rem color-mix(in srgb, var(--primary-color) 30%, transparent); }
        .cta-main:hover { transform: translateY(-2px); }
        .cta-outline { color:var(--primary-color) !important; background:transparent; border:2px solid color-mix(in srgb, var(--primary-color) 35%, transparent); }
        .cta-outline:hover { background:color-mix(in srgb, var(--primary-color) 8%, transparent); border-color:var(--primary-color); }
    
        .map-card { position:relative; }
        .map-card iframe { width:100%; height:260px; border:0; display:block; filter:saturate(.85); }
        .map-link { position:absolute; inset-inline-start:1rem; bottom:1rem; display:inline-flex; align-items:center; gap:.5rem; padding:.55rem 1rem; border-radius:999px; font-weight:700; font-size:.9rem; color:#fff !important; background:var(--primary-color); box-shadow:0 .4rem 1rem rgba(0,0,0,.2); text-decoration:none; }
    </style>



    <!-- Tailwind Config -->
    <script>
        tailwind.config = {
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
                        tajawal: ['Tajawal', 'Segoe UI', 'Tahoma', 'Arial', 'sans-serif'],
                    }
                }
            }
        }
    </script>
</head>

<body class="font-sans antialiased font-loading" style="background-color: var(--background-color); font-family: var(--font-family);">
    <!-- Navigation -->
    <nav class="main-navigation fixed top-0 w-full nav-bg backdrop-blur-sm z-50 shadow-sm">
        <div class="content-container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center logo-{{ $facility->logo_position ?? 'left' }}">
                    <img src="{{ $facility->logo_url ?? asset('images/madar-negotiation-logo.svg') }}" alt="{{ $facility->name }}" class="h-8 w-auto">
                    <span class="ml-3 text-xl font-bold nav-text">{{ $facility->name }}</span>
                </div>
                <div class="hidden md:flex items-center gap-6">
                    <a href="#about" class="nav-text transition-colors">{{ __('facilities.show.about') }}</a>
                    <a href="#services" class="nav-text transition-colors">{{ __('خدماتنا') }}</a>
                    <a href="#process" class="nav-text transition-colors">{{ __('كيف نعمل') }}</a>
                    <a href="#contact" class="nav-text transition-colors">{{ __('facilities.show.contact') }}</a>
                    <a href="{{ route('public.facilities.appointment.form', $facility) }}"
                       class="btn-primary text-white px-6 py-2 font-semibold">
                        {{ __('facilities.show.book_now') }}
                    </a>
                </div>
                <div class="md:hidden">
                    <button type="button" class="nav-text" onclick="toggleMobileMenu()">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>
            </div>
        </div>
        <!-- Mobile menu -->
        <div id="mobile-menu" class="hidden md:hidden nav-bg border-t">
            <div class="px-2 pt-2 pb-3 space-y-1">
                <a href="#about" class="block px-3 py-2 nav-text">{{ __('facilities.show.about') }}</a>
                <a href="#services" class="block px-3 py-2 nav-text">{{ __('خدماتنا') }}</a>
                <a href="#process" class="block px-3 py-2 nav-text">{{ __('كيف نعمل') }}</a>
                <a href="#contact" class="block px-3 py-2 nav-text">{{ __('facilities.show.contact') }}</a>
                <a href="{{ route('public.facilities.appointment.form', $facility) }}"
                   class="block px-3 py-2 btn-primary text-white text-center font-semibold">
                    {{ __('facilities.show.book_now') }}
                </a>
            </div>
        </div>
    </nav>

    @php
        $siteFacility = $facility_raw ?? $facility;
        $savedSections = data_get($siteFacility->customization_settings ?? [], 'sections', []);
        // In preview the unsaved switches come with the request
        $previewSections = ($isPreview ?? false) && is_array(request('sections')) ? request('sections') : [];
        $sectionOn = function ($key) use ($savedSections, $previewSections) {
            if (array_key_exists($key, $previewSections)) return (bool) $previewSections[$key];
            return ($savedSections[$key] ?? true) !== false;
        };
        // Editable headings: unsaved values from the preview request win, then the saved row for this language
        $siteLocale = app()->getLocale();
        $textRow = null;
        if (($isPreview ?? false) && is_array(request('site_texts'))) {
            $textRow = collect(request('site_texts'))->firstWhere('locale', $siteLocale) ?? collect(request('site_texts'))->first();
        }
        if (!$textRow) {
            $rows = $siteFacility->siteTexts()->get();
            $textRow = optional($rows->firstWhere('locale', $siteLocale) ?? $rows->first())->toArray();
        }
        $siteText = fn ($key, $default) => filled($textRow[$key] ?? null) ? $textRow[$key] : $default;
        // Section order chosen by the company (flex order on the sections wrapper)
        $orderList = ($isPreview ?? false) && is_array(request('section_order')) ? request('section_order') : data_get($siteFacility->customization_settings ?? [], 'section_order', []);
        $orderList = array_values(array_unique(array_merge((array) $orderList, ['works', 'services', 'process', 'cta', 'contact'])));
        $orderOf = fn ($key) => array_search($key, $orderList, true) + 1;
    @endphp
    <!-- Landing Page Hero Section -->
    @if($sectionOn('tpl_hero'))
    <div class="relative overflow-hidden hero-bg min-h-screen flex items-center">
        <!-- Background with overlay -->
        <div class="absolute inset-0 hero-overlay"></div>
        <div class="absolute inset-0 hero-blueprint" aria-hidden="true"></div>

        <!-- Hero Content -->
        <div class="relative z-10 w-full">
            <div class="content-container mx-auto px-4 sm:px-6 lg:px-8 py-20 lg:py-32">
                <div class="text-center text-white fade-in">
                    <!-- Badge -->
                    <div class="inline-flex items-center space-x-2 space-x-reverse bg-white/10 backdrop-blur-sm rounded-full px-4 py-2 mb-6">
                        @if($facility->is_verified)
                            <div class="flex items-center">
                                <i class="fas fa-shield-halved text-green-400 ml-2"></i>
                                <span class="text-sm">{{ __('facilities.facility_card.verified') }}</span>
                            </div>
                        @endif
                        @if($facility->is_featured)
                            <div class="flex items-center">
                                <i class="fas fa-crown text-yellow-400 ml-2"></i>
                                <span class="text-sm">{{ __('facilities.facility_card.featured') }}</span>
                            </div>
                        @endif
                    </div>

                    <h1 class="text-5xl md:text-6xl lg:text-7xl font-extrabold mb-6 leading-tight">
                        {{ $siteText('hero_title', $facility->name) }}
                    </h1>

                @if(\App\Helpers\FacilityHelper::isSingleMode())
                        <p class="text-xl lg:text-2xl text-gray-100 mb-8 leading-relaxed max-w-4xl mx-auto">
                        {{ config('app.name') }} - {{ $facility->description ?? __('facilities.show.no_description') }}
                    </p>
                @else
                        <p class="text-xl lg:text-2xl text-gray-100 mb-8 leading-relaxed max-w-4xl mx-auto">
                        {{ $siteText('hero_subtitle', $facility->description ?? __('facilities.show.no_description')) }}
                    </p>
                @endif

                    <!-- Company stats (only the ones that have a value) -->
                    @php
                        $fr = $facility_raw ?? $facility;
                        $siteProjectsCount = \App\Models\Product::where('facility_id', $fr->id)->projects()->count();
                        $siteTeamCount = class_exists(\App\Models\Employee::class) ? \App\Models\Employee::where('facility_id', $fr->id)->where('status', '!=', 'terminated')->count() : 0;
                        $siteYears = $fr->established_year ? max(1, now()->year - (int) $fr->established_year) : null;
                        $heroStats = array_values(array_filter([
                            $siteYears ? ['value' => $siteYears . '+', 'label' => __('سنوات خبرة')] : null,
                            $siteProjectsCount ? ['value' => $siteProjectsCount, 'label' => __('مشروع')] : null,
                            $siteTeamCount ? ['value' => $siteTeamCount, 'label' => __('فرد في الفريق')] : null,
                            ($fr->rating_count ?? 0) > 0 ? ['value' => number_format((float) $fr->rating, 1), 'label' => __('تقييم العملاء')] : null,
                        ]));
                    @endphp
                    @if(count($heroStats) && $sectionOn('kpis'))
                        <div class="hero-stats inline-flex flex-wrap justify-center gap-x-10 gap-y-4 mb-10 px-8 py-5 rounded-2xl {{ ($facility->enable_animations ?? true) ? 'fade-in' : '' }}">
                            @foreach($heroStats as $st)
                                <div class="text-center">
                                    <div class="text-3xl font-extrabold text-white leading-none">{{ $st['value'] }}</div>
                                    <div class="text-sm text-white/80 mt-1">{{ $st['label'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <!-- CTA Buttons -->
                    <div class="flex flex-col sm:flex-row gap-4 justify-center">
                        <a href="{{ route('public.facilities.appointment.form', $facility) }}"
                           class="btn-light inline-flex items-center justify-center px-8 py-4 font-bold text-lg transition-all duration-300 shadow-lg hover:shadow-xl">
                            <i class="fas fa-calendar-plus ml-2"></i>
                            {{ __('facilities.show.book_appointment') }}
                        </a>
                        <a href="{{ route('public.facilities.quote.form', $facility) }}"
                           class="btn-primary inline-flex items-center justify-center px-8 py-4 border-2 border-light text-light font-bold text-lg hover:bg-light hover:text-primary transition-all duration-300">
                            <i class="fas fa-file-invoice ml-2"></i>
                            {{ __('facilities.show.request_quote') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Decorative Elements -->
        @if($facility->enable_animations ?? true)
            <div class="absolute top-20 left-10 w-32 h-32 bg-white rounded-full opacity-10 floating-animation"></div>
            <div class="absolute bottom-20 right-10 w-48 h-48 bg-white rounded-full opacity-5 floating-animation" style="animation-delay: -3s;"></div>
        @endif

        <!-- Skyline + crane (decorative, takes the hero colour) -->
        <svg class="hero-skyline" viewBox="0 0 1440 220" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
            <g fill="currentColor">
                <rect x="40" y="120" width="70" height="100"/><rect x="120" y="80" width="54" height="140"/><rect x="184" y="140" width="90" height="80"/>
                <rect x="290" y="60" width="64" height="160"/><rect x="364" y="110" width="80" height="110"/><rect x="460" y="150" width="60" height="70"/>
                <rect x="900" y="100" width="70" height="120"/><rect x="980" y="50" width="58" height="170"/><rect x="1048" y="130" width="96" height="90"/>
                <rect x="1160" y="90" width="66" height="130"/><rect x="1236" y="140" width="84" height="80"/><rect x="1330" y="70" width="70" height="150"/>
            </g>
            <g class="hero-crane" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round">
                <path d="M700 220 V40 M720 220 V40 M700 60 L720 80 M720 60 L700 80 M700 100 L720 120 M720 100 L700 120 M700 140 L720 160 M720 140 L700 160 M700 180 L720 200 M720 180 L700 200"/>
                <path d="M600 40 H860 M640 40 L710 10 L860 40 M710 10 V40"/>
                <path d="M820 40 V95"/>
                <rect x="808" y="95" width="24" height="18" fill="currentColor" stroke="none"/>
            </g>
        </svg>
        <svg class="hero-curve" viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 80 V40 Q720 -20 1440 40 V80 Z"/></svg>
    </div>

    @endif

    <div class="site-sections" style="display:flex;flex-direction:column">
    <!-- Projects portfolio -->
    @php
        $fr = $facility_raw ?? $facility;
        $siteProjects = \App\Models\Product::where('facility_id', $fr->id)
            ->projects()
            ->with(['translations', 'lifecycleStage.translations', 'city', 'category.translations'])
            ->latest()
            ->take(6)
            ->get();
    @endphp
    @if($sectionOn('works') && $siteProjects->isNotEmpty())
    <div id="about" class="section-bg-alt section-spacing" style="order:{{ $orderOf('works') }}">
        <div class="content-container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-14 fade-in">
                <span class="reveal section-kicker">{{ __('أعمالنا') }}</span>
                <h2 class="text-4xl md:text-5xl font-bold text-heading mt-3 mb-4">{{ $siteText('works_title', __('مشاريع نفذناها ونعمل عليها')) }}</h2>
                <p class="text-lg text-muted max-w-2xl mx-auto">{{ $siteText('works_subtitle', $facility->description ?? '') }}</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($siteProjects as $p)
                    @php
                        $pt = $p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first();
                        $stage = $p->lifecycleStage?->translations->firstWhere('locale', app()->getLocale())?->name ?? $p->lifecycleStage?->translations->first()?->name;
                        $img = $p->main_image ? (str_starts_with($p->main_image, 'http') ? $p->main_image : asset('storage/' . $p->main_image)) : null;
                    @endphp
                    <article class="reveal project-card group rounded-2xl overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 section-bg-white">
                        <div class="project-cover h-48 relative" @if($img) style="background-image:url('{{ $img }}')" @endif>
                            @unless($img)<i class="fas fa-helmet-safety project-cover-icon"></i>@endunless
                            @if($stage)<span class="project-stage">{{ $stage }}</span>@endif
                        </div>
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-heading mb-2">{{ $pt->title ?? __('مشروع') }}</h3>
                            <p class="text-sm text-muted">
                                @if($p->category)<i class="fas fa-layer-group ml-1"></i>{{ $p->category->translations->firstWhere('locale', app()->getLocale())?->name ?? $p->category->translations->first()?->name }}@endif
                                @if($p->city) · <i class="fas fa-location-dot ml-1"></i>{{ $p->city->name ?? '' }}@endif
                            </p>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </div>
    @endif
    @php
        $servicesCatalog = [
            'general_contracting' => 'مقاولات عامة',
            'turnkey' => 'تشطيب وتسليم مفتاح',
            'construction' => 'أعمال إنشائية',
            'finishing' => 'أعمال التشطيب',
            'mep' => 'أعمال كهرباء وميكانيكا (MEP)',
            'plumbing' => 'أعمال السباكة',
            'electrical' => 'أعمال الكهرباء',
            'hvac' => 'التكييف والتهوية (HVAC)',
            'steel' => 'الهياكل المعدنية',
            'renovation' => 'ترميم وتجديد',
            'interior' => 'تصميم وتنفيذ داخلي',
            'exterior' => 'واجهات خارجية',
        ];
        $servicesEnabled = data_get($facility_raw->customization_settings ?? $facility->customization_settings ?? [], 'content.services.enabled');
        $visibleServices = is_array($servicesEnabled)
            ? array_filter($servicesCatalog, fn ($label, $key) => (bool) ($servicesEnabled[$key] ?? false), ARRAY_FILTER_USE_BOTH)
            : ($facility_raw->isContractor() ?? false ? $servicesCatalog : []);
    @endphp
    @if(count($visibleServices) > 0 && $sectionOn('services'))
    <!-- Services Section -->
    <div id="services" class="section-bg-white section-spacing" style="order:{{ $orderOf('services') }}">
        <div class="content-container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <span class="reveal section-kicker">{{ __('خدماتنا') }}</span>
                <h2 class="text-4xl md:text-5xl font-bold text-heading mt-3 mb-6">{{ $siteText('services_title', __('كل ما يحتاجه مشروعك تحت سقف واحد')) }}</h2>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-6 max-w-5xl mx-auto">
                @php($serviceIcons = ['general' => 'fa-helmet-safety', 'construction' => 'fa-building', 'turnkey' => 'fa-key', 'finishing' => 'fa-paint-roller', 'mep' => 'fa-gears', 'plumbing' => 'fa-faucet-drip', 'electrical' => 'fa-bolt', 'hvac' => 'fa-fan', 'steel' => 'fa-industry', 'renovation' => 'fa-hammer', 'interior' => 'fa-couch', 'exterior' => 'fa-border-all'])
                @foreach($visibleServices as $serviceKey => $label)
                    <div class="reveal service-card section-bg-alt rounded-2xl p-6 shadow-sm flex items-center gap-4">
                        <span class="service-icon"><i class="fas {{ $serviceIcons[$serviceKey] ?? 'fa-screwdriver-wrench' }}"></i></span>
                        <p class="font-semibold text-heading text-lg">{{ $label }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    @if(($executionRequestsCount ?? 0) > 0)
    <!-- Execution Requests Section -->
    <div id="execution-requests" class="section-bg-white section-spacing" style="order:{{ $orderOf('process') }}">
        <div class="content-container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-4xl md:text-5xl font-bold text-heading mb-6">طلبات التنفيذ</h2>
                <p class="text-xl text-muted">اطلع على أحدث طلبات التنفيذ لدى المنشأة</p>
                    </div>

                    @if(($executionRequests ?? collect())->count() > 0)
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-12">
                            @foreach(($executionRequests ?? collect())->take(6) as $req)
                                @php($t = $req->translations->firstWhere('locale', app()->getLocale()))
                                <div class="facility-card bg-white rounded-2xl p-6 shadow-lg hover:shadow-xl transition-shadow">
                                    <div class="flex items-start justify-between mb-4">
                                        <div class="flex-1">
                                            <h3 class="text-lg font-bold text-heading mb-1">{{ $t->title ?? ('طلب #' . $req->id) }}</h3>
                                            <div class="text-sm text-muted">{{ $req->type }}</div>
                                        </div>
                                        <span class="text-xs px-3 py-1 rounded-full bg-primary-100 text-primary">{{ $req->status }}</span>
                                    </div>
                                    @if(!empty($t?->description))
                                        <p class="text-sm text-muted line-clamp-3">{{ $t->description }}</p>
                                    @endif
                                    <div class="mt-4 text-xs text-gray-500">
                                        {{ $req->created_at ? $req->created_at->diffForHumans() : '' }}
                                    </div>
                                </div>
                            @endforeach
                        </div>

                <div class="text-center">
                    <a href="{{ route('public.execution.marketplace', ['facility_id' => $facility->id]) }}"
                       class="btn-primary inline-flex items-center px-8 py-4 border-2 border-primary-600 text-primary font-bold text-lg hover:bg-primary-600 hover:text-white transition-all duration-300">
                        عرض جميع الطلبات
                        <i class="fas fa-arrow-right mr-2"></i>
                    </a>
                        </div>
                    @else
                <div class="text-center py-16">
                    <i class="fas fa-gavel text-6xl text-muted mb-6"></i>
                    <h3 class="text-2xl font-bold text-heading mb-4">لا توجد طلبات تنفيذ حاليا</h3>
                    <p class="text-muted">سيتم إضافة طلبات التنفيذ قريبا</p>
                        </div>
                    @endif
                </div>
            </div>
    @endif

    <!-- How we work -->
    @if($sectionOn('why_choose'))
    <div id="process" class="section-bg-alt section-spacing" style="order:{{ $orderOf('process') }}">
        <div class="content-container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-14">
                <span class="reveal section-kicker">{{ __('كيف نعمل') }}</span>
                <h2 class="text-4xl md:text-5xl font-bold text-heading mt-3">{{ $siteText('process_title', __('من أول تواصل حتى التسليم')) }}</h2>
            </div>
            <ol class="process-steps grid grid-cols-1 md:grid-cols-5 gap-6">
                @foreach([
                    ['icon' => 'fa-comments', 'title' => __('تواصل وطلب'), 'text' => __('تخبرنا عن مشروعك وتطلب عرض سعر')],
                    ['icon' => 'fa-map-location-dot', 'title' => __('زيارة الموقع'), 'text' => __('فريقنا يعاين الموقع ويحدد المطلوب')],
                    ['icon' => 'fa-file-signature', 'title' => __('عرض سعر وعقد'), 'text' => __('عرض واضح بالبنود ثم عقد بالدفعات')],
                    ['icon' => 'fa-helmet-safety', 'title' => __('التنفيذ'), 'text' => __('ننفذ على مراحل وتتابع التقدم أولا بأول')],
                    ['icon' => 'fa-key', 'title' => __('التسليم'), 'text' => __('فحص واستلام نهائي للمشروع')],
                ] as $i => $step)
                    <li class="reveal process-step text-center">
                        <span class="process-num">{{ $i + 1 }}</span>
                        <span class="process-icon"><i class="fas {{ $step['icon'] }}"></i></span>
                        <h3 class="font-bold text-heading text-lg mt-4 mb-1">{{ $step['title'] }}</h3>
                        <p class="text-sm text-muted">{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
    @endif
    <!-- CTA Section -->
    @if($sectionOn('cta'))
    <div class="hero-bg py-20 relative overflow-hidden" style="order:{{ $orderOf('cta') }}">
        <div class="absolute inset-0 hero-blueprint" aria-hidden="true"></div>
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center relative">
            <h2 class="text-4xl md:text-5xl font-bold text-white mb-6">
                {{ $siteText('cta_title', __('facilities.show.ready_to_start')) }}
            </h2>
            <p class="text-xl text-gray-100 mb-10 max-w-2xl mx-auto">
                {{ $siteText('cta_subtitle', __('facilities.show.contact_us_today')) }}
            </p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="{{ route('public.facilities.appointment.form', $facility) }}"
                   class="btn-light inline-flex items-center justify-center px-8 py-4 font-bold text-lg transition-all duration-300 shadow-lg hover:shadow-xl">
                    <i class="fas fa-calendar-check ml-2"></i>
                    {{ __('facilities.show.schedule_consultation') }}
                </a>
                <a href="#contact"
                   class="btn-primary inline-flex items-center justify-center px-8 py-4 border-2 border-light text-light font-bold text-lg hover:bg-light hover:text-primary transition-all duration-300">
                    <i class="fas fa-phone ml-2"></i>
                    {{ __('facilities.show.call_now') }}
                </a>
            </div>
        </div>
    </div>

    @endif

    <!-- Contact Section -->
    @if($sectionOn('contact'))
    <div id="contact" class="section-bg-alt py-20" style="order:{{ $orderOf('contact') }}">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-4xl md:text-5xl font-bold text-heading mb-6">{{ $siteText('contact_title', __('facilities.show.get_in_touch')) }}</h2>
                <p class="text-xl text-muted">{{ $siteText('contact_subtitle', __('facilities.show.contact_description')) }}</p>
                    </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12">
                <!-- Contact Info -->
                <div class="space-y-8">
                    @if($facility->phone)
                        <div class="reveal contact-card flex items-center gap-5 p-6 section-bg-white rounded-2xl shadow-lg hover:shadow-xl transition-shadow">
                            <div class="contact-icon">
                                <i class="fas fa-phone text-2xl text-primary"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-heading mb-2">{{ __('facilities.show.call_us') }}</h3>
                                <a href="tel:{{ $facility->phone }}" dir="ltr" class="contact-value hover:text-primary transition-colors text-lg">
                                    {{ $facility->phone }}
                        </a>
                    </div>
                </div>
                    @endif

                    @if($facility->email)
                        <div class="reveal contact-card flex items-center gap-5 p-6 section-bg-white rounded-2xl shadow-lg hover:shadow-xl transition-shadow">
                            <div class="contact-icon">
                                <i class="fas fa-envelope text-2xl text-primary"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-heading mb-2">{{ __('facilities.show.email_us') }}</h3>
                                <a href="mailto:{{ $facility->email }}" dir="ltr" class="contact-value hover:text-primary transition-colors text-lg break-all">
                                    {{ $facility->email }}
                                </a>
                            </div>
                        </div>
                    @endif

                    @if($facility->address)
                        <div class="reveal contact-card flex items-center gap-5 p-6 section-bg-white rounded-2xl shadow-lg hover:shadow-xl transition-shadow">
                            <div class="contact-icon">
                                <i class="fas fa-map-marker-alt text-2xl text-primary"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-heading mb-2">{{ __('facilities.show.visit_us') }}</h3>
                                <p class="contact-value text-lg">{{ $facility->address }}</p>
                            </div>
                        </div>
                    @endif

                    {{-- Map: exact pin when the company saved coordinates, otherwise its address --}}
                    @if($facility->latitude && $facility->longitude || $facility->address)
                        <div class="reveal map-card rounded-2xl overflow-hidden shadow-lg section-bg-white">
                            <iframe title="{{ __('موقعنا على الخريطة') }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                                src="https://maps.google.com/maps?q={{ urlencode($facility->latitude && $facility->longitude ? $facility->latitude . ',' . $facility->longitude : $facility->address) }}&z=15&hl={{ app()->getLocale() }}&output=embed"></iframe>
                            <a href="{{ $facility->google_maps_url ?: ('https://www.google.com/maps/search/?api=1&query=' . urlencode($facility->latitude && $facility->longitude ? $facility->latitude . ',' . $facility->longitude : $facility->address)) }}" target="_blank" rel="noopener" class="map-link"><i class="fas fa-diamond-turn-right"></i>{{ __('الاتجاهات') }}</a>
                        </div>
                    @endif

                </div>

                <!-- Quick Actions -->
                <div class="space-y-6">
                    <div class="action-card section-bg-white rounded-2xl p-8 shadow-lg">
                        <h3 class="text-2xl font-bold text-heading mb-6">{{ __('facilities.show.quick_actions') }}</h3>
                        <div class="space-y-3">
                            <a href="{{ route('public.facilities.quote.form', $facility) }}" class="cta-main">
                                <i class="fas fa-file-invoice-dollar"></i>{{ __('facilities.show.get_quote') }}
                            </a>
                            <a href="{{ route('public.facilities.appointment.form', $facility) }}" class="cta-outline">
                                <i class="fas fa-calendar-plus"></i>{{ __('facilities.show.book_appointment') }}
                            </a>
                            @if($facility->phone)
                                <a href="https://wa.me/{{ preg_replace('/\D/', '', (string) $facility->phone) }}" target="_blank" rel="noopener" class="cta-outline">
                                    <i class="fab fa-whatsapp"></i>{{ __('تواصل عبر واتساب') }}
                                </a>
                            @endif
                        </div>
                    </div>

                    <!-- Similar Facilities -->
                    @if(\App\Helpers\FacilityHelper::isMultiMode() && $similarFacilities->count() > 0)
                        <div class="facility-card section-bg-white rounded-2xl p-8 shadow-lg">
                            <h3 class="text-xl font-bold text-heading mb-6">{{ __('facilities.show.similar_facilities') }}</h3>
                            <div class="space-y-4">
                                @foreach($similarFacilities->take(3) as $similar)
                                <a href="{{ route('facility.site.home', $similar->slug ?? $similar->id) }}"
                                       class="flex items-center p-4 hover:bg-primary-50 rounded-xl transition-colors">
                                    <img src="{{ $similar->logo ?? 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?ixlib=rb-4.0.3&auto=format&fit=crop&w=100&q=80' }}"
                                             alt="{{ $similar->name }}" class="w-12 h-12 rounded-xl object-cover mr-4">
                                    <div>
                                            <h4 class="font-semibold text-heading">{{ $similar->name }}</h4>
                                        <p class="text-sm text-muted">{{ $similar->facilityCategory->name ?? '' }}</p>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

    @endif

    </div>{{-- /site-sections --}}

    <!-- Footer -->
    <footer class="bg-gray-900 text-white py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div>
                    <div class="flex items-center mb-4">
                        <img src="{{ $facility->logo ?? asset('images/madar-negotiation-logo.svg') }}" alt="{{ $facility->name }}" class="h-8 w-auto">
                        <span class="ml-3 text-xl font-bold">{{ $facility->name }}</span>
                    </div>
                    <p class="text-gray-300 mb-6">
                        {{ $facility->description ?? __('facilities.show.footer_description') }}
                    </p>
                    <div class="flex space-x-4">
                        @if($facility->website)
                            <a href="{{ $facility->website }}" target="_blank" class="text-gray-300 hover:text-white transition-colors">
                                <i class="fas fa-globe text-xl"></i>
                            </a>
                        @endif
                        @if($facility->facebook_url)
                            <a href="{{ $facility->facebook_url }}" target="_blank" class="text-gray-300 hover:text-white transition-colors">
                                <i class="fab fa-facebook-f text-xl"></i>
                            </a>
                        @endif
                        @if($facility->twitter_url)
                            <a href="{{ $facility->twitter_url }}" target="_blank" class="text-gray-300 hover:text-white transition-colors">
                                <i class="fab fa-twitter text-xl"></i>
                            </a>
                        @endif
                        @if($facility->instagram_url)
                            <a href="{{ $facility->instagram_url }}" target="_blank" class="text-gray-300 hover:text-white transition-colors">
                                <i class="fab fa-instagram text-xl"></i>
                            </a>
                        @endif
                        @if($facility->linkedin_url)
                            <a href="{{ $facility->linkedin_url }}" target="_blank" class="text-gray-300 hover:text-white transition-colors">
                                <i class="fab fa-linkedin-in text-xl"></i>
                            </a>
                        @endif
                    </div>
                </div>

                <div>
                    <h3 class="text-lg font-semibold mb-4 text-white">{{ __('facilities.show.quick_links') }}</h3>
                    <ul class="space-y-2">
                        <li><a href="#about" class="text-gray-300 hover:text-white transition-colors">{{ __('facilities.show.about') }}</a></li>
                        <li><a href="#services" class="text-gray-300 hover:text-white transition-colors">{{ __('خدماتنا') }}</a></li>
                        <li><a href="#process" class="text-gray-300 hover:text-white transition-colors">{{ __('كيف نعمل') }}</a></li>
                        <li><a href="#contact" class="text-gray-300 hover:text-white transition-colors">{{ __('facilities.show.contact') }}</a></li>
                        <li><a href="{{ route('public.facilities.appointment.form', $facility) }}" class="text-gray-300 hover:text-white transition-colors">{{ __('facilities.show.appointments') }}</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-lg font-semibold mb-4 text-white">{{ __('facilities.show.contact_info') }}</h3>
                    <ul class="space-y-2 text-gray-300">
                        @if($facility->phone)
                            <li class="flex items-center">
                                <i class="fas fa-phone ml-2"></i>
                                <span>{{ $facility->phone }}</span>
                            </li>
                        @endif
                        @if($facility->email)
                            <li class="flex items-center">
                                <i class="fas fa-envelope ml-2"></i>
                                <span>{{ $facility->email }}</span>
                            </li>
                        @endif
                        @if($facility->address)
                            <li class="flex items-center">
                                <i class="fas fa-map-marker-alt ml-2"></i>
                                <span>{{ $facility->address }}</span>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>

            <div class="border-t border-gray-800 mt-8 pt-8 text-center">
                <p class="text-gray-300">
                    &copy; {{ date('Y') }} {{ $facility->name }}. {{ __('facilities.show.all_rights_reserved') }}
                </p>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
        // Font loading optimization
        if ('fonts' in document) {
            document.fonts.ready.then(function() {
                document.body.classList.remove('font-loading');
                document.body.classList.add('font-loaded');
            });
        } else {
            // Fallback for browsers that don't support Font Loading API
            setTimeout(function() {
                document.body.classList.remove('font-loading');
                document.body.classList.add('font-loaded');
            }, 3000);
        }

        // Mobile menu toggle
        function toggleMobileMenu() {
            const menu = document.getElementById('mobile-menu');
            menu.classList.toggle('hidden');
        }

        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Reveal sections as they scroll into view (staggered inside each grid)
        (function () {
            var els = document.querySelectorAll('.reveal');
            var animate = @json((bool) ($facility->enable_animations ?? true));
            if (!animate || !('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('is-visible'); }); return; }
            els.forEach(function (e) {
                var sibs = e.parentElement ? Array.prototype.filter.call(e.parentElement.children, function (c) { return c.classList.contains('reveal'); }) : [e];
                e.style.transitionDelay = (Math.min(sibs.indexOf(e), 6) * 80) + 'ms';
            });
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); } });
            }, { rootMargin: '0px 0px -8% 0px' });
            els.forEach(function (e) { io.observe(e); });
        })();
        (function () {
            var nav = document.querySelector('.main-navigation');
            if (!nav) return;
            var on = function () { nav.classList.toggle('is-scrolled', window.scrollY > 20); };
            window.addEventListener('scroll', on, { passive: true }); on();
        })();

        // Add animation on scroll
        function animateOnScroll() {
            const elements = document.querySelectorAll('.fade-in');
            elements.forEach(element => {
                const elementTop = element.getBoundingClientRect().top;
                const elementVisible = 150;

                if (elementTop < window.innerHeight - elementVisible) {
                    element.style.opacity = '1';
                    element.style.transform = 'translateY(0)';
                }
            });
        }

        window.addEventListener('scroll', animateOnScroll);
        animateOnScroll(); // Run on page load

        // Close mobile menu when clicking outside
        document.addEventListener('click', function(event) {
            const menu = document.getElementById('mobile-menu');
            const button = event.target.closest('button');

            if (!menu.contains(event.target) && !button) {
                menu.classList.add('hidden');
            }
        });
    </script>
</body>
</html>

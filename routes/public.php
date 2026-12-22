<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\ProductController;
use App\Http\Controllers\Public\FacilityController;
use App\Http\Controllers\Public\CategoryController;
use App\Http\Controllers\Public\FacilityCategoryController;
use App\Http\Controllers\Public\FeatureController;
use App\Http\Controllers\Public\LanguageController;
use App\Http\Controllers\Public\SitemapController;
use App\Http\Controllers\Public\RssController;
use App\Http\Controllers\Public\StaticController;
use App\Http\Controllers\AI\LandStudyController;
use App\Http\Controllers\Public\CityController;
use App\Http\Controllers\Public\NewsletterController;
use App\Http\Controllers\Public\ErrorController;
use App\Http\Controllers\Public\BookingController;
use App\Http\Controllers\FacilitySite\SiteController;
use App\Http\Controllers\Admin\AdminPlanLotController;
use App\Http\Controllers\Public\AggregatedAdsController;
use App\Http\Controllers\Public\ProductRequestController;
use App\Http\Controllers\Public\MarketingProductRequestController;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

// Public Routes - لا تحتاج تسجيل دخول
Route::group([], function () {

    // Home Page
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/about', [HomeController::class, 'about'])->name('about');
    Route::get('/services', [HomeController::class, 'services'])->name('services');
    Route::get('/team', [HomeController::class, 'team'])->name('team');
    Route::get('/faq', [HomeController::class, 'faq'])->name('faq');
    Route::get('/sitemap', [HomeController::class, 'sitemap'])->name('sitemap');

    // Investment Properties Page (feature-flagged)
    if (config('features.public_investment_properties')) {
        Route::get('/investment-properties', [HomeController::class, 'investmentProperties'])
            ->name('investment-properties');
    }

    // Search Routes
    Route::get('/search', [SearchController::class, 'index'])->middleware('platform.mode:real_estate')->name('search');
    Route::get('/search/products', [SearchController::class, 'products'])->middleware('platform.mode:real_estate')->name('search.products');
    Route::get('/search/facilities', [SearchController::class, 'facilities'])->middleware('platform.mode:real_estate')->name('search.facilities');
    Route::get('/search/advanced', [SearchController::class, 'advanced'])->middleware('platform.mode:real_estate')->name('search.advanced');
    Route::get('/search/map', [SearchController::class, 'map'])->middleware('platform.mode:real_estate')->name('search.map');
    Route::get('/search/quick', [SearchController::class, 'quickSearch'])->middleware('platform.mode:real_estate')->name('search.quick');

    Route::get('/ads', [AggregatedAdsController::class, 'index'])->name('ads.index');

    Route::get('/plans/ajlan', [SearchController::class, 'ajlanPlan'])
        ->name('plans.ajlan');

    Route::get('/plans/ajlan/osm-roads', [SearchController::class, 'ajlanOsmRoads'])
        ->name('plans.ajlan.osm_roads');

    Route::get('/plans/ajlan/cad/points', [SearchController::class, 'ajlanCadPoints'])
        ->name('plans.ajlan.cad.points');

    Route::get('/plans/ajlan/cad/texts', [SearchController::class, 'ajlanCadTexts'])
        ->name('plans.ajlan.cad.texts');

    Route::get('/plans/ajlan/cad/lines', [SearchController::class, 'ajlanCadLines'])
        ->name('plans.ajlan.cad.lines');

    Route::get('/plans/ajlan/cad/polylines', [SearchController::class, 'ajlanCadPolylines'])
        ->name('plans.ajlan.cad.polylines');

    Route::get('/plans/ajlan/cad/manifest', [SearchController::class, 'ajlanCadManifest'])
        ->name('plans.ajlan.cad.manifest');

    Route::get('/plans/ajlan/cad/file/{file}', [SearchController::class, 'ajlanCadFile'])
        ->name('plans.ajlan.cad.file');

    Route::get('/plans/ajlan/cad/dxf/{file}', [SearchController::class, 'ajlanCadDxfFile'])
        ->name('plans.ajlan.cad.dxf');

    Route::get('/plans/ajlan/phase1/{kind}', [SearchController::class, 'ajlanPhase1GeoJson'])
        ->name('plans.ajlan.phase1');

    Route::get('/plans/ajlan/lots/{lot}', [SearchController::class, 'ajlanLotShow'])
        ->name('plans.ajlan.lots.show');

    Route::get('/debug/ajlan-phase1-fixed', function () {
        $path = base_path('resources/New/ajlan_phase1_fix_package (1)/ajlan_phase1_fixed.blade.php');
        if (!is_file($path)) {
            abort(404);
        }
        return Blade::render(File::get($path), []);
    })->name('debug.ajlan_phase1_fixed');

    Route::view('/plans/ajlan/auto-detected-parcels', 'public.plans.plans')
        ->name('plans.ajlan.auto_detected_parcels');

    Route::prefix('/plans/{slug}')->group(function () {
        Route::get('/lots-manage', [AdminPlanLotController::class, 'publicIndex']);
        Route::middleware(['auth', 'role:admin'])->group(function () {
            Route::post('/lots-manage/import', [AdminPlanLotController::class, 'import']);
            Route::post('/lots-manage/import-from-extraction', [AdminPlanLotController::class, 'importFromExtractionView']);
            Route::post('/lots-manage/{lot}', [AdminPlanLotController::class, 'update']);
        });
    });

    // Contact Routes
    Route::get('/contact', [ContactController::class, 'index'])->name('contact');
    Route::post('/contact', [ContactController::class, 'sendMessage'])->name('contact.send')->middleware('throttle:10,1');
    // Alias name expected by landing template
    Route::post('/contact-home', [ContactController::class, 'sendMessage'])->name('contact.home.store')->middleware('throttle:10,1');
    Route::get('/contact/quote', [ContactController::class, 'quote'])->name('contact.quote');
    Route::post('/contact/quote', [ContactController::class, 'requestQuote'])->name('contact.quote.send')->middleware('throttle:10,1');
    Route::get('/contact/feedback', [ContactController::class, 'feedback'])->name('contact.feedback');
    Route::post('/contact/feedback', [ContactController::class, 'sendFeedback'])->name('contact.feedback.send')->middleware('throttle:10,1');
    Route::get('/contact/branches', [ContactController::class, 'branches'])->name('contact.branches');
    Route::get('/contact/location', [ContactController::class, 'location'])->name('contact.location');

    // Product Routes
    Route::get('/products', [ProductController::class, 'index'])->middleware('platform.mode:real_estate')->name('products.index');
    Route::get('/products/featured', [ProductController::class, 'featured'])->middleware('platform.mode:real_estate')->name('products.featured');
    Route::get('/products/latest', [ProductController::class, 'latest'])->middleware('platform.mode:real_estate')->name('products.latest');
    Route::get('/products/search', [ProductController::class, 'search'])->middleware('platform.mode:real_estate')->name('products.search');
    Route::get('/products/map', [ProductController::class, 'map'])->middleware('platform.mode:real_estate')->name('products.map');
    Route::get('/products/{product}/pdf', [ProductController::class, 'pdf'])->middleware('platform.mode:real_estate')->name('products.pdf');
    Route::get('/products/{product}/pdf/html', [ProductController::class, 'pdfHtml'])->middleware('platform.mode:real_estate')->name('products.pdf.html');
    Route::get('/products/{product}/gallery', [ProductController::class, 'gallery'])->middleware('platform.mode:real_estate')->name('products.gallery');
    Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('platform.mode:real_estate')->name('products.show');
    Route::get('/categories/{category}/products', [ProductController::class, 'byCategory'])->middleware('platform.mode:real_estate')->name('products.by-category');
    Route::get('/facilities/{facility}/products', [ProductController::class, 'byFacility'])->middleware('platform.mode:real_estate')->name('products.by-facility');

    // Facility Routes
    Route::middleware(['facility.mode', 'platform.mode:real_estate'])->group(function () {
        Route::get('/facilities', [FacilityController::class, 'index'])->name('facilities.index');
        Route::get('/facilities/featured', [FacilityController::class, 'featured'])->name('facilities.featured');
        Route::get('/facilities/search', [FacilityController::class, 'search'])->name('facilities.search');
        Route::get('/facilities/map', [FacilityController::class, 'map'])->name('facilities.map');
        Route::get('/facility-categories/{category}/facilities', [FacilityController::class, 'byCategory'])->name('facilities.by-category');
    });

    // Legacy facility profile/forms only redirect to the facility's own site, which
    // exists for every facility type, so they are not limited to real-estate mode.
    Route::middleware(['facility.mode'])->group(function () {
        // Single public facility page: redirect legacy public facility profile to the Facility Site
        Route::get('/facilities/{facility}', function ($facility) {
            return redirect()->route('facility.site.home', $facility);
        })->name('facilities.show');
        // Legacy public forms for appointment and quote => redirect to site contact section
        Route::get('/facilities/{facility}/appointment', function ($facility) {
            return redirect()->to(route('facility.site.home', $facility) . '#contact');
        })->name('facilities.appointment.form');
        Route::get('/facilities/{facility}/quote', function ($facility) {
            return redirect()->to(route('facility.site.home', $facility) . '#contact');
        })->name('facilities.quote.form');
    });

    // Category Routes
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');

    // Facility Category Routes
    Route::get('/facility-categories', [FacilityCategoryController::class, 'index'])->name('facility-categories.index');
    Route::get('/facility-categories/{category}', [FacilityCategoryController::class, 'show'])->name('facility-categories.show');

    // Feature Routes
    Route::get('/features', [FeatureController::class, 'index'])->name('features.index');
    Route::get('/features/{feature}', [FeatureController::class, 'show'])->name('features.show');

    // Cities Routes
    Route::get('/cities', [CityController::class, 'index'])->name('cities.index');
    Route::get('/cities/{city}', [CityController::class, 'show'])->name('cities.show');
    Route::get('/cities/{city}/products', [CityController::class, 'products'])->name('cities.products');
    Route::get('/cities/{city}/facilities', [CityController::class, 'facilities'])->name('cities.facilities');

    // Booking Routes (require authentication)
    Route::middleware('auth')->group(function () {
        Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::get('/bookings/{id}/success', [BookingController::class, 'success'])->name('bookings.success');
        Route::get('/bookings/{id}', [BookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('/bookings/{id}/reschedule', [BookingController::class, 'reschedule'])->name('bookings.reschedule');
    });

    // User Actions (require authentication)
    Route::middleware('auth')->group(function () {

        // Product Actions
        Route::post('/products/{product}/comment', [ProductController::class, 'addComment'])->name('products.comment');
        Route::post('/products/{product}/favorite', [ProductController::class, 'addToFavorites'])->name('products.favorite.add');
        Route::delete('/products/{product}/favorite', [ProductController::class, 'removeFromFavorites'])->name('products.favorite.remove');

        // Facility Actions
        Route::post('/facilities/{facility}/rate', [FacilityController::class, 'rate'])->name('facilities.rate');
        Route::post('/facilities/{facility}/favorite', [FacilityController::class, 'addToFavorites'])->name('facilities.favorite.add');
        Route::delete('/facilities/{facility}/favorite', [FacilityController::class, 'removeFromFavorites'])->name('facilities.favorite.remove');
        Route::post('/facilities/{facility}/quote', [FacilityController::class, 'requestQuote'])->name('facilities.quote');
        Route::post('/facilities/{facility}/appointment', [FacilityController::class, 'bookAppointment'])->name('facilities.appointment');
    });

    // Language Routes
    Route::get('/language/{locale}', [LanguageController::class, 'change'])->name('language.change');

    // Sitemap Routes
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.xml');
    Route::get('/sitemap-products.xml', [SitemapController::class, 'products'])->name('sitemap.products');
    Route::get('/sitemap-facilities.xml', [SitemapController::class, 'facilities'])->name('sitemap.facilities');
    Route::get('/sitemap-categories.xml', [SitemapController::class, 'categories'])->name('sitemap.categories');

    // RSS Feeds
    Route::get('/rss/products', [RssController::class, 'products'])->name('rss.products');
    Route::get('/rss/facilities', [RssController::class, 'facilities'])->name('rss.facilities');
    Route::get('/rss/news', [RssController::class, 'news'])->name('rss.news');

    // Static Pages
    Route::get('/how-it-works', [StaticController::class, 'howItWorks'])->name('how-it-works');
    Route::get('/suppliers', [StaticController::class, 'suppliers'])->name('suppliers');
    Route::get('/factories', [StaticController::class, 'factories'])->name('factories');
    // Building materials: factory and supplier products, and quote requests on them
    Route::get('/materials', [\App\Http\Controllers\Public\MaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials/{product}/quote', [\App\Http\Controllers\Public\MaterialController::class, 'requestQuote'])
        ->middleware('throttle:5,1')->name('materials.quote');
    Route::get('/pricing', [StaticController::class, 'pricing'])->name('pricing');
    Route::view('/platform', 'public.platform')->name('platform');

    // Owners submit a project for the platform (as broker) to review and publish to the marketplace
    Route::get('/submit-project', [\App\Http\Controllers\Public\ProjectSubmissionController::class, 'form'])
        ->middleware('platform.mode:contracting')->name('project-submissions.form');
    Route::post('/submit-project', [\App\Http\Controllers\Public\ProjectSubmissionController::class, 'store'])
        ->middleware(['platform.mode:contracting', 'throttle:5,1'])->name('project-submissions.store');
    Route::get('/testimonials', [StaticController::class, 'testimonials'])->name('testimonials');
    Route::get('/blog', [StaticController::class, 'blog'])->name('blog');
    Route::get('/blog/{post}', [StaticController::class, 'blogPost'])->name('blog.post');
    Route::get('/news', [StaticController::class, 'news'])->name('news');
    Route::get('/news/{article}', [StaticController::class, 'newsArticle'])->name('news.article');
    Route::get('/careers', [StaticController::class, 'careers'])->name('careers');
    Route::get('/careers/{job}', [StaticController::class, 'jobDetails'])->name('careers.job');
    Route::post('/careers/{job}/apply', [StaticController::class, 'applyForJob'])->name('careers.apply')->middleware('throttle:10,1');
    
    // Footer Pages
    Route::get('/terms', [StaticController::class, 'terms'])->name('terms');
    Route::get('/privacy', [StaticController::class, 'privacy'])->name('privacy');
    Route::get('/cookies', [StaticController::class, 'cookies'])->name('cookies');
    Route::get('/advertising', [StaticController::class, 'advertising'])->name('advertising');

    // Newsletter
    Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->name('newsletter.subscribe')->middleware('throttle:10,1');
    Route::post('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe')->middleware('throttle:10,1');

    // Public AI land study (no auth)
    Route::get('/investment-studies', [LandStudyController::class, 'form'])->name('public.investment-studies.form');
    Route::post('/investment-studies', [LandStudyController::class, 'submit'])->middleware('throttle:5,60')->name('public.investment-studies.submit');

    // Public product request (with voice + AI matching)
    Route::get('/request-product', [ProductRequestController::class, 'form'])->name('product-requests.form');
    Route::post('/request-product/analyze', [ProductRequestController::class, 'analyze'])->name('product-requests.analyze')->middleware('throttle:10,60');
    Route::post('/request-product', [ProductRequestController::class, 'store'])->name('product-requests.store')->middleware('throttle:10,1');

    // Public marketing product request (with voice + AI matching)
    Route::get('/request-marketing-product', [MarketingProductRequestController::class, 'form'])->name('marketing-product-requests.form');
    Route::post('/request-marketing-product/analyze', [MarketingProductRequestController::class, 'analyze'])->name('marketing-product-requests.analyze')->middleware('throttle:10,60');
    Route::post('/request-marketing-product', [MarketingProductRequestController::class, 'store'])->name('marketing-product-requests.store')->middleware('throttle:10,1');

    // Error Pages
    Route::get('/404', [ErrorController::class, 'notFound'])->name('404');
    Route::get('/500', [ErrorController::class, 'serverError'])->name('500');
    Route::get('/maintenance', [ErrorController::class, 'maintenance'])->name('maintenance');

    // Facility public site (initial integration)
    Route::prefix('/site/{facility}')
        ->name('facility.site.')
        ->group(function(){
            Route::get('/services', [\App\Http\Controllers\FacilitySite\ServiceController::class, 'index'])->name('services.index');
            Route::get('/services/{slug}', [\App\Http\Controllers\FacilitySite\ServiceController::class, 'show'])->name('services.show');

            Route::get('/partners', [\App\Http\Controllers\FacilitySite\PartnerController::class, 'index'])->name('partners.index');
            Route::get('/partners/{slug}', [\App\Http\Controllers\FacilitySite\PartnerController::class, 'show'])->name('partners.show');
            Route::get('/faqs', [\App\Http\Controllers\FacilitySite\FaqController::class, 'index'])->name('faqs.index');
            Route::get('/gallery', [\App\Http\Controllers\FacilitySite\GalleryController::class, 'index'])->name('gallery.index');
            Route::get('/gallery/{slug}', [\App\Http\Controllers\FacilitySite\GalleryController::class, 'show'])->name('gallery.show');
            Route::get('/page/{slug}', [\App\Http\Controllers\FacilitySite\PageController::class, 'show'])->name('pages.show');
            // Landing contact form (compatibility with touralbina template)
            Route::post('/contact', [\App\Http\Controllers\Public\ContactController::class, 'sendMessage'])->name('contact.home.store')->middleware('throttle:10,1');
            // Tenders (example + pdf)
            Route::get('/tenders/example', [\App\Http\Controllers\FacilitySite\TenderController::class, 'example'])->name('tenders.example');
            Route::get('/tenders/{tender}/pdf/preview', [\App\Http\Controllers\FacilitySite\TenderController::class, 'previewPdf'])->name('tenders.pdf.preview');
            Route::get('/tenders/{tender}/pdf/download', [\App\Http\Controllers\FacilitySite\TenderController::class, 'downloadPdf'])->name('tenders.pdf.download');
        });

    // Dynamic Routes - This should be the LAST route to catch any remaining public.* routes
    Route::get('/{slug}', function ($slug) {
        return \App\Services\DynamicRouteService::handleRoute('public.' . $slug);
    })->name('dynamic.public')->where('slug', '.*');
});

<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use App\Services\LanguageService;
use App\Helpers\LanguageHelper;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LanguageService::class, function ($app) {
            return new LanguageService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Error messages on every form name fields in the user's language, never by their raw keys
        \Illuminate\Support\Facades\Validator::resolver(
            fn ($translator, $data, $rules, $messages, $attributes) => new \App\Support\LocalizedValidator($translator, $data, $rules, $messages, $attributes)
        );

        // On a local Windows/Laragon machine php.ini may point curl at a missing CA bundle
        // (cURL error 77), which breaks every outgoing HTTPS call (AI, integrations).
        // Locally only: point Laravel's HTTP client at a CA bundle that exists.
        if ($this->app->environment('local')) {
            try {
                $configured = (string) ini_get('curl.cainfo');
                if ($configured === '' || ! is_file($configured)) {
                    foreach ([env('LOCAL_CA_BUNDLE'), 'C:/laragon/etc/ssl/cacert.pem'] as $bundle) {
                        if ($bundle && is_file($bundle)) {
                            \Illuminate\Support\Facades\Http::globalOptions(['verify' => $bundle]);
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // never block boot over this
            }
        }

        // Trust the proxy in front of the app (see config/app.php trusted_proxies)
        if ($proxies = config('app.trusted_proxies')) {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // $model->translations->forLocale(): the row for the current locale, then Arabic, then any.
        if (!\Illuminate\Support\Collection::hasMacro('forLocale')) {
            \Illuminate\Support\Collection::macro('forLocale', function (?string $locale = null) {
                /** @var \Illuminate\Support\Collection $this */
                return $this->firstWhere('locale', $locale ?? app()->getLocale())
                    ?? $this->firstWhere('locale', 'ar')
                    ?? $this->first();
            });
        }

        // Register Blade directives for language helpers
        Blade::directive('lang', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::trans($expression); ?>";
        });

        Blade::directive('langChoice', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::transChoice($expression); ?>";
        });

        Blade::directive('isRTL', function () {
            return "<?php echo App\Helpers\LanguageHelper::isRTL() ? 'rtl' : 'ltr'; ?>";
        });

        Blade::directive('direction', function () {
            return "<?php echo App\Helpers\LanguageHelper::getDirection(); ?>";
        });

        Blade::directive('textAlign', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getTextAlign(); ?>";
        });

        Blade::directive('float', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getFloat($side); ?>";
        });

        Blade::directive('margin', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getMargin($side); ?>";
        });

        Blade::directive('padding', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getPadding($side); ?>";
        });

        Blade::directive('border', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getBorder($side); ?>";
        });

        Blade::directive('position', function ($side = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getPosition($side); ?>";
        });

        Blade::directive('transform', function ($direction = 'left') {
            return "<?php echo App\Helpers\LanguageHelper::getTransform($direction); ?>";
        });

        Blade::directive('flexDirection', function () {
            return "<?php echo App\Helpers\LanguageHelper::getFlexDirection(); ?>";
        });

        Blade::directive('justifyContent', function ($side = 'start') {
            return "<?php echo App\Helpers\LanguageHelper::getJustifyContent($side); ?>";
        });

        Blade::directive('alignItems', function ($side = 'start') {
            return "<?php echo App\Helpers\LanguageHelper::getAlignItems($side); ?>";
        });

        Blade::directive('order', function ($position = 'first') {
            return "<?php echo App\Helpers\LanguageHelper::getOrder($position); ?>";
        });

        Blade::directive('cityName', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::getCityName($expression); ?>";
        });

        Blade::directive('cityDescription', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::getCityDescription($expression); ?>";
        });

        Blade::directive('categoryName', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::getCategoryName($expression); ?>";
        });

        Blade::directive('categoryDescription', function ($expression) {
            return "<?php echo App\Helpers\LanguageHelper::getCategoryDescription($expression); ?>";
        });

        // Set pagination theme to Bootstrap 5
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Share language data with all views
        view()->composer('*', function ($view) {
            $languageService = app(LanguageService::class);
            $view->with('currentLanguage', $languageService->getCurrentLanguage());
            $view->with('currentLanguageData', $languageService->getCurrentLanguageData());
            $view->with('isRTL', $languageService->isRTL());
            $view->with('languageSwitcher', $languageService->getLanguageSwitcherData());
        });


    }
}

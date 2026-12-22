<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('otp-request', function (Request $request) {
            $phone = (string) $request->input('phone_number', '');
            $key = $phone !== '' ? ('otp-req:' . $phone) : ('otp-req-ip:' . $request->ip());
            return Limit::perMinute(5)->by($key);
        });

        // Password login: 5 tries a minute per phone, 20 per IP (stops guessing passwords)
        RateLimiter::for('password-login', function (Request $request) {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone_number', ''));

            return [
                Limit::perMinute(5)->by('pwd-login:' . $phone),
                Limit::perMinute(20)->by('pwd-login-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $phone = (string) $request->input('phone_number', '');
            $key = $phone !== '' ? ('otp-ver:' . $phone) : ('otp-ver-ip:' . $request->ip());
            return Limit::perMinute(10)->by($key);
        });

        // Enable route caching in production
        if ($this->app->environment('production')) {
            $this->app->booted(function () {
                $this->app['router']->getRoutes()->refreshNameLookups();
                $this->app['router']->getRoutes()->refreshActionLookups();
            });
        }

        $this->routes(function () {
            // API Routes
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            // Web Routes - Main application routes
            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            // Admin Routes - Admin panel routes
            Route::middleware(['web', 'auth', 'role:admin'])
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Facility Routes - Facility management routes
            Route::middleware(['web', 'auth', 'facility.gate', \App\Http\Middleware\HideForbiddenActions::class])
                ->prefix('facility')
                ->name('facility.')
                ->group(base_path('routes/facility.php'));

            // Client Routes - Client dashboard routes (accessible to any authenticated user)
            Route::middleware(['web', 'auth'])
                ->prefix('client')
                ->name('client.')
                ->group(base_path('routes/client.php'));

            // Public Routes - Public website routes
            Route::middleware('web')
                ->name('public.')
                ->group(base_path('routes/public.php'));


        });
    }
}

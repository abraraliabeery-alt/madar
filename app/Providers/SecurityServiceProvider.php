<?php

namespace App\Providers;

use App\Http\Middleware\Security\EnsureTwoFactor;
use App\Support\Security\TwoFactor;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Two-factor authentication on every web request, and the SSO / two-factor routes. */
class SecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['router']->pushMiddlewareToGroup('web', EnsureTwoFactor::class);

        // A fresh sign-in must pass the second factor again (SSO marks it passed right after login)
        Event::listen(Login::class, function () {
            if ($this->app->bound('session.store')) {
                $this->app['session.store']->forget(TwoFactor::SESSION_KEY);
            }
        });

        if (!$this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/security.php'));
        }
    }
}

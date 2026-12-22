<?php

namespace App\Providers;

use App\Events\InvoiceCancelled;
use App\Http\Middleware\Integration\AuthenticateApiKey;
use App\Http\Middleware\Integration\Idempotency;
use App\Http\Middleware\Integration\IntegrationRequest;
use App\Http\Middleware\Integration\RequireScope;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCertificate;
use App\Models\PurchaseOrder;
use App\Observers\IntegrationEventsObserver;
use App\Support\Integration\ApiError;
use App\Support\Integration\Webhooks;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Wires the enterprise integration API: routes, middleware, per-key rate limit, webhook events. */
class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Integrations\Support\IntegrationRegistry::class);
        $this->app->singleton(\App\Integrations\Support\IntegrationManager::class);
    }

    public function boot(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('integration.request', IntegrationRequest::class);
        $router->aliasMiddleware('integration.key', AuthenticateApiKey::class);
        $router->aliasMiddleware('integration.scope', RequireScope::class);
        $router->aliasMiddleware('integration.idempotency', Idempotency::class);

        // The per-key rate limit lives in AuthenticateApiKey, so it always runs once the key is known.

        if (!$this->app->routesAreCached()) {
            Route::middleware(['integration.request', \Illuminate\Routing\Middleware\SubstituteBindings::class])
                ->prefix('api/integration/v1')
                ->name('integration.v1.')
                ->group(base_path('routes/integration.php'));
        }

        // Observers instantiate the model, so each model's own boot listeners run before these
        foreach ([Invoice::class, Payment::class, PaymentCertificate::class, PurchaseOrder::class, Employee::class] as $model) {
            $model::observe(IntegrationEventsObserver::class);
        }
        Event::listen(InvoiceCancelled::class, fn (InvoiceCancelled $e) => Webhooks::dispatch('invoice.cancelled', $e->invoice));
    }
}

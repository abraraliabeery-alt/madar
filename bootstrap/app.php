<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        api: __DIR__.'/../routes/api.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Register custom middleware
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'verified' => \App\Http\Middleware\EnsureEmailIsVerified::class,
            'facility.mode' => \App\Http\Middleware\FacilityModeMiddleware::class,
            'facility.access' => \App\Http\Middleware\FacilityModeMiddleware::class,
            'platform.mode' => \App\Http\Middleware\PlatformModeMiddleware::class,
            'activity' => \App\Http\Middleware\ActivityMiddleware::class,
            'facility.gate' => \App\Http\Middleware\FacilityGate::class,
        ]);
        
        // Add SetLocale middleware to web middleware group
        $middleware->web(append: [
            \App\Http\Middleware\MaintenanceModeMiddleware::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\CaptureReferral::class,
        ]);
    })
    ->withProviders([
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule aborts (abort(422, 'message')) on normal form posts: go back to the
        // form with the message instead of showing a bare error page.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() === 422 && !$request->expectsJson() && !$request->isMethod('GET') && $e->getMessage() !== '') {
                return back()->withInput()->with('error', $e->getMessage());
            }
        });
        // Accounting rule violations (closed period, etc.) thrown from models: same treatment.
        $exceptions->render(function (\DomainException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            if (!$request->isMethod('GET')) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        });
    })->create();

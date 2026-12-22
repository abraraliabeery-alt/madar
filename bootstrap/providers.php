<?php

return [
    Laravel\Sanctum\SanctumServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\AuthServiceProvider::class,
    // Before RouteServiceProvider: its public "/{slug}" catch-all would otherwise shadow /api/integration/v1
    App\Providers\IntegrationServiceProvider::class,
    App\Providers\DedicatedInstanceServiceProvider::class,
    App\Providers\RouteServiceProvider::class,
];

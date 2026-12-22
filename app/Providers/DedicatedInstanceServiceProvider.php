<?php

namespace App\Providers;

use App\Http\Middleware\Dedicated\EnforceDedicatedInstance;
use App\Models\Facility;
use App\Support\Dedicated\DedicatedInstance;
use Illuminate\Support\ServiceProvider;

/** One-company deployments (DEDICATED_FACILITY_ID) and the company export/import commands. */
class DedicatedInstanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Only in a one-company deployment: an ordinary install runs nothing extra on any request
        if (DedicatedInstance::facilityId() === null) {
            return;
        }

        $router = $this->app['router'];
        $router->pushMiddlewareToGroup('web', EnforceDedicatedInstance::class);
        $router->pushMiddlewareToGroup('api', EnforceDedicatedInstance::class);

        // No second company can be created in a dedicated instance, from any screen or API
        Facility::creating(function (Facility $f) {
            $fid = DedicatedInstance::facilityId();
            if ($fid !== null && !DedicatedInstance::$importing && (int) $f->id !== $fid) {
                throw new \DomainException(__('هذه نسخة مخصصة لشركة واحدة؛ لا يمكن إنشاء منشأة أخرى.'));
            }
        });
    }
}

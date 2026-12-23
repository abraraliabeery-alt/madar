<?php

namespace App\Http\Middleware\Dedicated;

use App\Models\Facility;
use App\Support\Dedicated\DedicatedInstance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * In a dedicated instance: no sign-up or new companies, the public marketplace is closed, other
 * companies' websites are hidden, and the platform-admin area keeps only the pages that make
 * sense for one company.
 */
class EnforceDedicatedInstance
{
    private const REGISTRATION_ROUTES = ['register', 'register.type', 'register.cancel', 'facility.onboarding.*', 'admin.facilities.create', 'admin.facilities.store'];

    private const ALWAYS_OPEN = ['public.404', 'public.500', 'public.maintenance'];

    public function handle(Request $request, Closure $next)
    {
        $fid = DedicatedInstance::facilityId();
        if ($fid === null) {
            return $next($request);
        }

        // API sign-up (unnamed route)
        if ($request->isMethod('POST') && preg_match('#^api/(v\d+/)?(auth/)?register$#', $request->path())) {
            abort(404);
        }
        if ($request->routeIs(...self::REGISTRATION_ROUTES)) {
            abort(404);
        }

        // company websites: only this company's
        if ($request->routeIs('facility.site.home', 'public.facility.site.*')) {
            $param = $request->route('facility');
            $param = $param instanceof Facility ? $param->getKey() : $param;
            $own = Facility::whereKey($fid)->first();
            abort_unless($own && in_array((string) $param, [(string) $own->id, (string) $own->slug], true), 404);

            return $next($request);
        }

        // the public marketplace
        if ($request->routeIs('public.*') && !$request->routeIs(...self::ALWAYS_OPEN)) {
            if ($request->routeIs('public.home') && $request->isMethod('GET')) {
                if (Auth::check()) {
                    return redirect()->route(Auth::user()->facilities()->exists() ? 'facility.dashboard' : 'client.dashboard');
                }
                if (config('dedicated.home') === 'site' && ($own = Facility::find($fid))) {
                    return redirect()->route('facility.site.home', $own->slug ?: $own->id);
                }

                return redirect()->route('login');
            }
            abort(404);
        }

        // platform-admin area: allowed sections only
        if ($request->routeIs('admin.*')) {
            $section = explode('.', (string) $request->route()?->getName())[1] ?? '';
            abort_unless(in_array($section, config('dedicated.admin_routes', []), true), 404);
        }

        return $next($request);
    }
}

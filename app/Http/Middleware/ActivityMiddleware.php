<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Usage: ->middleware('activity:manufacturing').
 * The page exists only for companies that switched that business activity on; for everyone else it is a 404.
 */
class ActivityMiddleware
{
    public function handle(Request $request, Closure $next, string $code)
    {
        $facility = $request->user()?->mainFacility();
        abort_unless($facility && $facility->hasActivity(trim($code)), 404);

        return $next($request);
    }
}

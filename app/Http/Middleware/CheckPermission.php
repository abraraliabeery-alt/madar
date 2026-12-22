<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next, ...$permissions)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        // Check if user has any of the required permissions (facility job roles are scoped to their facility)
        foreach ($permissions as $permission) {
            if (\App\Support\FacilityAccess::can($user, $permission) || $user->hasPermission($permission)) {
                return $next($request);
            }
        }

        // If user doesn't have any of the required permissions
        if ($request->expectsJson()) {
            return response()->json(['message' => 'غير مصرح لك بالوصول'], 403);
        }

        return redirect()->route('home')->with('error', 'غير مصرح لك بالوصول لهذه الصفحة');
    }
}

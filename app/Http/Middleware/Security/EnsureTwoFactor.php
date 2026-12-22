<?php

namespace App\Http\Middleware\Security;

use App\Support\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Runs on every web request, whatever way the user signed in (password, SMS code, remember-me,
 * SSO): asks for the authenticator code once per session, and sends members of a company that
 * requires two-factor to set it up before anything else.
 */
class EnsureTwoFactor
{
    private const OPEN_ROUTES = ['two-factor.*', 'sso.*', 'logout'];

    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (!$user || $request->routeIs(...self::OPEN_ROUTES)) {
            return $next($request);
        }

        // two_factor_enabled is kept in step with a confirmed credential; it saves a query for everyone else
        if ($user->two_factor_enabled && TwoFactor::enabled($user)) {
            if (TwoFactor::passed($user)) {
                return $next($request);
            }
            if ($request->isMethod('GET') && !$request->expectsJson()) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return $request->expectsJson()
                ? response()->json(['message' => __('أدخل رمز التحقق الثنائي'), 'two_factor_required' => true], 403)
                : redirect()->route('two-factor.challenge');
        }

        if ($this->companyRequiresIt($user->id)) {
            return $request->expectsJson()
                ? response()->json(['message' => __('شركتك تشترط تفعيل التحقق الثنائي'), 'two_factor_setup_required' => true], 403)
                : redirect()->route('two-factor.setup')->with('error', __('شركتك تشترط تفعيل التحقق الثنائي قبل المتابعة.'));
        }

        return $next($request);
    }

    private function companyRequiresIt(int $userId): bool
    {
        return DB::table('facility_user')
            ->join('facility_security_settings as s', 's.facility_id', '=', 'facility_user.facility_id')
            ->where('facility_user.user_id', $userId)->where('s.require_two_factor', true)->exists();
    }
}

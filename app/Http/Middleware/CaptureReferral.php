<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Keeps a referral code (?ref=CODE) from any page a visitor opens, so it is still there when they create their
 * account, whatever page they sign up from. Used once, then forgotten (see PhoneOtpAuthController::applyReferral).
 */
class CaptureReferral
{
    public function handle(Request $request, Closure $next)
    {
        $code = $request->query('ref');
        if (is_string($code) && preg_match('/^[A-Za-z0-9]{4,32}$/', $code) && !$request->user() && $request->hasSession()) {
            $request->session()->put('referral_code', $code);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Support\AuditTrail;
use App\Support\Security\Totp;
use App\Support\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/** The user's own two-factor settings, and the code prompt after sign-in. */
class TwoFactorController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Managing an active second factor needs this session to have passed it. */
    private function guardManage()
    {
        $user = Auth::user();
        if (TwoFactor::enabled($user) && !TwoFactor::passed($user)) {
            return redirect()->route('two-factor.challenge');
        }

        return null;
    }

    public function setup()
    {
        if ($r = $this->guardManage()) {
            return $r;
        }
        $user = Auth::user();
        $required = TwoFactor::requiredFor($user);
        if (TwoFactor::enabled($user)) {
            return view('security.two-factor.manage', [
                'remaining' => TwoFactor::remainingRecoveryCodes($user),
                'required' => $required,
                'since' => TwoFactor::credential($user)->confirmed_at,
            ]);
        }
        $cred = TwoFactor::begin($user);
        $account = $user->email && !str_ends_with($user->email, '@example.local') ? $user->email : ($user->phone_number ?: ('user-' . $user->id));
        $uri = Totp::uri($cred->secret, $account, config('app.name', 'App'));

        return view('security.two-factor.setup', [
            'secret' => trim(chunk_split($cred->secret, 4, ' ')),
            'qr' => TwoFactor::qrSvg($uri),
            'required' => $required,
        ]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:12']);
        $user = Auth::user();
        if ($tooMany = $this->throttle($request)) {
            return $tooMany;
        }
        $codes = TwoFactor::confirm($user, $request->input('code'));
        if (!$codes) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return back()->withErrors(['code' => __('الرمز غير صحيح. تأكد من ضبط وقت الجوال وأعد المحاولة.')]);
        }
        RateLimiter::clear($this->throttleKey($request));
        TwoFactor::markPassed($user);
        AuditTrail::event(null, 'user_two_factor', $user->id, 'enabled', null, ['user_id' => $user->id]);

        return redirect()->route('two-factor.recovery')->with('two_factor_recovery_codes', $codes);
    }

    public function recovery(Request $request)
    {
        $codes = $request->session()->get('two_factor_recovery_codes');
        if (!$codes) {
            return redirect()->route('two-factor.setup');
        }

        return view('security.two-factor.recovery', ['codes' => $codes]);
    }

    public function regenerate(Request $request)
    {
        if ($r = $this->guardManage()) {
            return $r;
        }
        $request->validate(['code' => 'required|string|max:20']);
        if ($tooMany = $this->throttle($request)) {
            return $tooMany;
        }
        $user = Auth::user();
        if (!TwoFactor::check($user, $request->input('code'))) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return back()->withErrors(['code' => __('الرمز غير صحيح')]);
        }
        AuditTrail::event(null, 'user_two_factor', $user->id, 'recovery_codes_regenerated', null, ['user_id' => $user->id]);

        return redirect()->route('two-factor.recovery')->with('two_factor_recovery_codes', TwoFactor::regenerateRecoveryCodes($user));
    }

    public function disable(Request $request)
    {
        if ($r = $this->guardManage()) {
            return $r;
        }
        $request->validate(['code' => 'required|string|max:20']);
        $user = Auth::user();
        if (TwoFactor::requiredFor($user)) {
            return back()->with('error', __('لا يمكن الإيقاف: شركتك تشترط التحقق الثنائي.'));
        }
        if ($tooMany = $this->throttle($request)) {
            return $tooMany;
        }
        if (!TwoFactor::check($user, $request->input('code'))) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return back()->withErrors(['code' => __('الرمز غير صحيح')]);
        }
        TwoFactor::disable($user);
        AuditTrail::event(null, 'user_two_factor', $user->id, 'disabled', null, ['user_id' => $user->id]);

        return redirect()->route('two-factor.setup')->with('success', __('تم إيقاف التحقق الثنائي.'));
    }

    public function challenge()
    {
        $user = Auth::user();
        if (!TwoFactor::enabled($user) || TwoFactor::passed($user)) {
            return redirect()->intended('/');
        }

        return view('security.two-factor.challenge');
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);
        $user = Auth::user();
        if ($tooMany = $this->throttle($request)) {
            return $tooMany;
        }
        if (!TwoFactor::check($user, $request->input('code'))) {
            RateLimiter::hit($this->throttleKey($request), 60);
            AuditTrail::event(null, 'user_two_factor', $user->id, 'challenge_failed', null, ['user_id' => $user->id, 'ip' => $request->ip()]);

            return back()->withErrors(['code' => __('الرمز غير صحيح')]);
        }
        RateLimiter::clear($this->throttleKey($request));
        $request->session()->regenerate();
        TwoFactor::markPassed($user);

        return redirect()->intended($user->facilities()->exists() ? route('facility.dashboard') : '/');
    }

    private function throttleKey(Request $request): string
    {
        return 'two-factor:' . Auth::id();
    }

    private function throttle(Request $request)
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey($request), self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($this->throttleKey($request));

            return back()->withErrors(['code' => __('محاولات كثيرة. أعد المحاولة بعد :s ثانية.', ['s' => $seconds])]);
        }

        return null;
    }
}

<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\Security\FacilitySecuritySetting;
use App\Models\Security\SsoIdentity;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\Security\OidcClient;
use App\Support\Security\OidcException;
use App\Support\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Sign in with your company account": the work email's domain picks the company, the company's
 * own identity provider signs the user in, and the account is matched only among that company's
 * members (by a linked identity, or the first time by the verified email).
 */
class SsoController extends Controller
{
    private const SESSION = 'sso_pending';

    public function start()
    {
        return view('security.sso.start');
    }

    public function begin(Request $request)
    {
        $data = $request->validate(['email' => 'required|email:filter|max:190']);
        $email = strtolower($data['email']);
        $matches = FacilitySecuritySetting::where('sso_enabled', true)->get()
            ->filter(fn (FacilitySecuritySetting $s) => $s->ssoReady() && $s->ownsEmailDomain($email));
        if ($matches->count() !== 1) {
            // none, or a domain claimed by two companies: never guess which company to use
            return back()->withInput()->withErrors(['email' => __('لا يوجد دخول موحد مفعل لنطاق هذا البريد. استخدم طريقة الدخول المعتادة أو راجع مسؤول شركتك.')]);
        }

        return $this->redirectToProvider($request, $matches->first(), $email);
    }

    /** Direct link for a company (e.g. a button on its own site): /sso/company/{facility}. */
    public function company(Request $request, int $facility)
    {
        $settings = FacilitySecuritySetting::where('facility_id', $facility)->first();
        if (!$settings || !$settings->ssoReady()) {
            return redirect()->route('sso.start')->withErrors(['email' => __('الدخول الموحد غير مفعل لهذه الشركة.')]);
        }

        return $this->redirectToProvider($request, $settings, null);
    }

    private function redirectToProvider(Request $request, FacilitySecuritySetting $settings, ?string $email)
    {
        try {
            $auth = (new OidcClient($settings))->authorizationRequest(route('sso.callback'), $email);
        } catch (\Throwable $e) {
            Log::warning('SSO discovery failed', ['facility_id' => $settings->facility_id, 'error' => $e->getMessage()]);

            return redirect()->route('sso.start')->withErrors(['email' => __('تعذر الاتصال بمزود الهوية لشركتك. حاول لاحقا.')]);
        }
        $request->session()->put(self::SESSION, [
            'facility_id' => $settings->facility_id, 'state' => $auth['state'], 'nonce' => $auth['nonce'],
            'verifier' => $auth['verifier'], 'at' => time(),
        ]);

        return redirect()->away($auth['url']);
    }

    public function callback(Request $request)
    {
        $pending = $request->session()->pull(self::SESSION);
        $fail = fn (string $msg, ?string $log = null, array $ctx = []) => tap(
            redirect()->route('sso.start')->withErrors(['email' => $msg]),
            fn () => $log ? Log::warning('SSO sign-in refused: ' . $log, $ctx) : null
        );

        if (!$pending || !is_string($request->query('state')) || !hash_equals($pending['state'], $request->query('state')) || time() - $pending['at'] > 600) {
            return $fail(__('انتهت صلاحية طلب الدخول. ابدأ من جديد.'), 'state');
        }
        if ($request->filled('error')) {
            return $fail(__('ألغى مزود الهوية الدخول: :e', ['e' => mb_substr((string) $request->query('error'), 0, 60)]));
        }
        $settings = FacilitySecuritySetting::where('facility_id', $pending['facility_id'])->first();
        if (!$settings || !$settings->ssoReady() || !is_string($request->query('code'))) {
            return $fail(__('الدخول الموحد غير مفعل لهذه الشركة.'));
        }

        $client = new OidcClient($settings);
        try {
            $claims = $client->finish($request->query('code'), route('sso.callback'), $pending['verifier'], $pending['nonce']);
        } catch (OidcException $e) {
            return $fail(__('تعذر التحقق من هويتك لدى مزود شركتك.'), $e->getMessage(), ['facility_id' => $settings->facility_id]);
        } catch (\Throwable $e) {
            return $fail(__('تعذر الاتصال بمزود الهوية لشركتك. حاول لاحقا.'), 'provider error', ['facility_id' => $settings->facility_id, 'error' => $e->getMessage()]);
        }

        $fid = (int) $settings->facility_id;
        $issuer = (string) $claims['iss'];
        $email = $client->verifiedEmail($claims);
        $isMember = fn (int $userId) => DB::table('facility_user')->where('facility_id', $fid)->where('user_id', $userId)->exists();

        $identity = SsoIdentity::where('facility_id', $fid)->where('issuer', $issuer)->where('subject', (string) $claims['sub'])->first();
        $user = $identity && $isMember($identity->user_id) ? User::find($identity->user_id) : null;

        if (!$user) {
            // first sign-in: link by the verified email, only to a member of this company
            if (!$email || !$settings->ownsEmailDomain($email)) {
                return $fail(__('بريدك لدى مزود الهوية غير موثق أو لا يتبع نطاقات الشركة.'), 'email', ['facility_id' => $fid]);
            }
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])
                ->whereIn('id', DB::table('facility_user')->where('facility_id', $fid)->select('user_id'))->first();
            if (!$user) {
                return $fail(__('لا يوجد حساب بهذا البريد ضمن فريق الشركة. اطلب من مسؤول الشركة إضافتك أولا.'), 'no member', ['facility_id' => $fid]);
            }
            $identity = SsoIdentity::updateOrCreate(
                ['facility_id' => $fid, 'issuer' => $issuer, 'subject' => (string) $claims['sub']],
                ['user_id' => $user->id, 'provider' => $settings->sso_provider, 'email' => $email]
            );
            AuditTrail::event($fid, SsoIdentity::class, $identity->id, 'linked', null, ['user_id' => $user->id, 'provider' => $settings->sso_provider]);
        }

        $identity->forceFill(['last_login_at' => now(), 'email' => $email ?? $identity->email])->save();
        Auth::login($user);
        $request->session()->regenerate();
        if ($settings->sso_satisfies_two_factor) {
            TwoFactor::markPassed($user);   // the company's IdP enforces its own MFA
        }
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('facility.dashboard'));
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\User;
use App\Services\AuthenticaOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class PhoneOtpAuthController extends Controller
{
    private function normalizePhone(string $input, string $defaultRegion = 'SA'): string
    {
        // Arabic and Persian digits are typed on many phones: ٠٥٥… is the same as 055…
        $s = strtr(trim($input), array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789')));
        $s = preg_replace('/[^0-9+]/', '', $s) ?? '';
        if ($s === '') {
            return '';
        }

        if (class_exists('\\libphonenumber\\PhoneNumberUtil')) {
            try {
                $util = \libphonenumber\PhoneNumberUtil::getInstance();
                $proto = $util->parse($s, strtoupper($defaultRegion));
                if (!$util->isValidNumber($proto)) {
                    return '';
                }
                return $util->format($proto, \libphonenumber\PhoneNumberFormat::E164);
            } catch (\Throwable $e) {
                Log::warning('Phone normalization failed, falling back', [
                    'input' => $input,
                    'defaultRegion' => $defaultRegion,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $digits = preg_replace('/\D/', '', $s) ?? '';
        if ($digits === '') {
            return '';
        }

        if ($defaultRegion === 'SA') {
            if (str_starts_with($digits, '9665') && strlen($digits) === 12) {
                return '+' . $digits;
            }
            if (str_starts_with($digits, '05') && strlen($digits) === 10) {
                return '+966' . substr($digits, 1);
            }
            if (str_starts_with($digits, '5') && strlen($digits) === 9) {
                return '+966' . $digits;
            }
            if (str_starts_with($digits, '966') && strlen($digits) === 12) {
                return '+' . $digits;
            }
        }

        return '';
    }

    /** Where a user lands once signed in. */
    private function enter(User $user, string $loginIntent)
    {
        if (method_exists($user, 'hasRole') && $user->hasRole('admin')) {
            return redirect()->route('admin.dashboard');
        }

        // Anyone who already belongs to a company (owner or team member) goes to its dashboard:
        // never turn a company employee into a "client" account by accident.
        if ($user->facilities()->exists()) {
            return redirect()->intended(route('facility.dashboard'));
        }

        // Someone who chose a company account but left before naming it continues from there
        if ($loginIntent === 'facility' || $user->hasRole('facility')) {
            if (method_exists($user, 'assignRole')) {
                $user->assignRole('facility');
            }

            return redirect()->route('facility.onboarding.create');
        }

        // Default client intent: ensure the user has the client role
        if (method_exists($user, 'assignRole')) {
            $user->assignRole('client');
        }

        return redirect()->intended('/dashboard');
    }

    /** A dedicated instance belongs to one company: no new accounts there. */
    private function signUpOpen(): bool
    {
        return \App\Support\Dedicated\DedicatedInstance::facilityId() === null;
    }

    /** The visitor came from a "register your company" button. */
    private function wantsFacility(): bool
    {
        return str_ends_with((string) parse_url((string) session('url.intended'), PHP_URL_PATH), '/register/facility');
    }

    /**
     * One page for everyone: a known number signs in; a new one is kept here (nothing is saved in the
     * database yet) until its owner chooses the account type in the next step.
     */
    private function askForType(Request $request, string $phone, string $passwordHash, bool $verified = false)
    {
        $request->session()->put('signup', [
            'phone' => $phone, 'password' => $passwordHash, 'verified' => $verified, 'until' => now()->addMinutes(20)->timestamp,
        ]);

        return redirect()->route('phone.otp.login.form');
    }

    private function pendingSignUp(Request $request): ?array
    {
        $pending = $request->session()->get('signup');

        return is_array($pending) && $pending['until'] >= now()->timestamp && $this->signUpOpen() ? $pending : null;
    }

    private function localPhone(string $phone): string
    {
        return preg_replace('/^\+966/', '0', $phone);
    }

    /** Second step for a new number: the account is created once its type is chosen. */
    public function completeSignUp(Request $request)
    {
        $pending = $this->pendingSignUp($request);
        if (!$pending) {
            $request->session()->forget('signup');

            return redirect()->route('phone.otp.login.form')->with('notice', __('انتهت مدة التسجيل، اكتب رقمك وكلمة المرور من جديد.'));
        }

        $data = $request->validate(['login_intent' => ['required', 'in:client,facility']], ['login_intent.*' => __('اختر نوع الحساب')]);
        $request->session()->forget('signup');

        // The number was registered from another device in the meantime
        if ($this->findUserByPhone($pending['phone'])) {
            return redirect()->route('phone.otp.login.form')->withInput(['phone_number' => $this->localPhone($pending['phone'])])
                ->with('notice', __('هذا الرقم لديه حساب. ادخل بكلمة المرور.'));
        }

        $user = User::create([
            'name' => $this->localPhone($pending['phone']),
            'email' => $pending['phone'] . '@example.local',
            'phone_number' => $pending['phone'],
            'password' => $pending['password'],
        ]);
        $this->applyReferral($user, $request->session()->get('referral_code'));

        if ($pending['verified']) {
            $user->phone_verified_at = Carbon::now();
        }
        $user->last_login_at = Carbon::now();
        $user->save();
        Auth::login($user, true);

        return $this->enter($user, $data['login_intent']);
    }

    /** "Change the number" on the second step. */
    public function cancelSignUp(Request $request)
    {
        $phone = $request->session()->pull('signup')['phone'] ?? null;

        return redirect()->route('phone.otp.login.form')->withInput(['phone_number' => $phone ? $this->localPhone($phone) : null]);
    }

    /** Phone codes prove who owns the number; without them support has to help. */
    public function showForgotForm(AuthenticaOtpService $otp)
    {
        return view('auth.forgot-password', ['otpEnabled' => $otp->isConfigured()]);
    }

    public function showPhoneForm(Request $request, AuthenticaOtpService $otp)
    {
        if ($pending = $this->pendingSignUp($request)) {
            return view('auth.account-type', [
                'phone' => $this->localPhone($pending['phone']),
                'type' => $this->wantsFacility() ? 'facility' : null,
            ]);
        }

        return view('auth.phone-login', [
            'otpEnabled' => $otp->isConfigured(),
            'signUpOpen' => $this->signUpOpen(),
            'wantsFacility' => $this->wantsFacility(),
        ]);
    }

    public function passwordLogin(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone_number' => ['required', 'string'],
            'password' => ['required', 'string'],
            'login_intent' => ['nullable', 'in:client,facility,admin'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $inputPhone = trim((string) $request->input('phone_number'));
        $phone = $this->normalizePhone($inputPhone, 'SA');
        $password = (string) $request->input('password');

        if ($phone === '') {
            return back()->withErrors([
                'phone_number' => __('رقم الجوال غير صحيح'),
            ])->withInput();
        }

        $user = $this->findUserByPhone($phone) ?? User::where('phone_number', $inputPhone)->first();

        if (!$user) {
            if (!$this->signUpOpen()) {
                return back()->withErrors(['phone_number' => __('لا يوجد حساب بهذا الرقم')])->withInput($request->only('phone_number'));
            }
            if (mb_strlen($password) < 8) {
                return back()->withErrors(['password' => __('هذا الرقم جديد. اختر كلمة مرور من 8 أحرف على الأقل لإنشاء حسابك.')])->withInput($request->only('phone_number'));
            }

            return $this->askForType($request, $phone, Hash::make($password));
        }

        if (!Hash::check($password, (string) $user->password)) {
            return back()->withErrors([
                'password' => __('كلمة المرور غير صحيحة'),
            ])->withInput($request->only('phone_number'));
        }

        $user->last_login_at = Carbon::now();
        $user->save();

        Auth::login($user, true);

        return $this->enter($user, (string) $request->input('login_intent', 'client'));
    }

    /** The same number may be stored as +9665…, 9665… or 05… on older accounts. */
    private function findUserByPhone(string $phone): ?User
    {
        $digits = ltrim($phone, '+');
        $forms = [$phone, $digits];
        if (str_starts_with($digits, '966')) {
            $forms[] = '0' . substr($digits, 3);
        }

        return User::whereIn('phone_number', $forms)->get()
            ->sortBy(fn ($u) => array_search($u->phone_number, $forms, true))->first();
    }

    /** Every code costs money, so sending is limited per phone, per visitor and per day. */
    private function sendLimitError(Request $request, string $phone): ?string
    {
        $daily = (int) config('services.authentica.daily_limit', 50);
        $limits = [
            ['otp-send-minute:' . $phone, 1, 60],
            ['otp-send-day:' . $phone, 5, 86400],
            ['otp-send-ip:' . $request->ip(), 10, 3600],
        ];
        if ($daily > 0) {
            $limits[] = ['otp-send-all:' . now()->toDateString(), $daily, 86400];
        }

        foreach ($limits as $n => [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $n === 0
                    ? __('تم إرسال رمز قبل قليل، انتظر دقيقة ثم حاول مرة أخرى')
                    : __('تم تجاوز الحد المسموح لإرسال الرموز، ادخل بكلمة المرور أو حاول لاحقا');
            }
        }
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        return null;
    }

    public function sendOtp(Request $request, AuthenticaOtpService $otp)
    {
        $input = $request->only('phone_number', 'login_intent');
        $reset = $request->boolean('reset');
        $form = $reset ? 'password.forgot' : 'phone.otp.login.form';
        $fail = fn (string $message) => redirect()->route($form)
            ->withErrors(['phone_number' => $message])->withInput($input);

        $validator = Validator::make($input, [
            'phone_number' => ['required', 'string'],
            'login_intent' => ['nullable', 'in:client,facility,admin'],
        ]);

        if ($validator->fails()) {
            return redirect()->route($form)->withErrors($validator)->withInput($input);
        }

        if (!$otp->isConfigured()) {
            return $fail(__('الدخول برمز الجوال غير متاح حاليا، ادخل بكلمة المرور'));
        }

        $phone = $this->normalizePhone((string) $request->input('phone_number'), 'SA');
        if ($phone === '') {
            return $fail(__('رقم الجوال غير صحيح'));
        }

        // Saudi numbers only: international codes cost far more
        if (!str_starts_with($phone, '+9665')) {
            return $fail(__('رمز التحقق متاح لأرقام الجوال السعودية فقط'));
        }

        if (($reset || !$this->signUpOpen()) && !$this->findUserByPhone($phone)) {
            return $fail(__('لا يوجد حساب بهذا الرقم'));
        }

        if ($error = $this->sendLimitError($request, $phone)) {
            return $fail($error);
        }

        if (!$otp->send($phone)) {
            return $fail(__('تعذر إرسال رمز التحقق، ادخل بكلمة المرور أو حاول لاحقا'));
        }

        $request->session()->put('otp_phone_number', $phone);
        $request->session()->put('otp_reset', $reset);
        $request->session()->put('otp_login_intent', $request->input('login_intent'));

        return redirect()->route('phone.otp.verify.form');
    }

    public function showVerifyForm(Request $request)
    {
        $phone = (string) $request->session()->get('otp_phone_number', '');
        if ($phone === '') {
            return redirect()->route('phone.otp.login.form');
        }

        return view('auth.phone-verify', [
            'phone_number' => $phone,
            'isNewUser' => $this->findUserByPhone($phone) === null,
            'isReset' => (bool) $request->session()->get('otp_reset'),
        ]);
    }

    public function verify(Request $request, AuthenticaOtpService $otp)
    {
        $phone = (string) $request->session()->get('otp_phone_number', '');
        if ($phone === '') {
            return redirect()->route('phone.otp.login.form');
        }

        $user = $this->findUserByPhone($phone);
        $reset = $user && $request->session()->get('otp_reset');

        // Checked before the code: a code works once, so a weak password must not use it up
        $validator = Validator::make($request->all(), [
            'otp' => ['required', 'digits_between:4,8'],
            'password' => $user && !$reset ? ['nullable'] : ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'otp.*' => __('أدخل رمز التحقق بالأرقام كما وصلك'),
            'password.required' => __('اختر كلمة مرور لحسابك الجديد'),
            'password.min' => __('كلمة المرور يجب ألا تقل عن 8 أحرف'),
            'password.confirmed' => __('كلمتا المرور غير متطابقتين'),
        ]);

        if ($validator->fails()) {
            return redirect()->route('phone.otp.verify.form')->withErrors($validator);
        }

        $attempts = 'otp-verify-phone:' . $phone;
        if (RateLimiter::tooManyAttempts($attempts, 5)) {
            return redirect()->route('phone.otp.verify.form')->withErrors([
                'otp' => __('محاولات كثيرة، انتظر 10 دقائق ثم اطلب رمزا جديدا'),
            ]);
        }
        RateLimiter::hit($attempts, 600);

        $result = $otp->verify($phone, (string) $request->input('otp'));

        if ($result !== AuthenticaOtpService::VALID) {
            return redirect()->route('phone.otp.verify.form')->withErrors([
                'otp' => $result === AuthenticaOtpService::ERROR
                    ? __('تعذر التحقق من الرمز الآن، حاول بعد قليل')
                    : __('رمز التحقق غير صحيح أو انتهت صلاحيته'),
            ]);
        }

        RateLimiter::clear($attempts);
        $loginIntent = $request->session()->get('otp_login_intent');
        $request->session()->forget(['otp_phone_number', 'otp_login_intent', 'otp_reset']);

        if (!$user && !$loginIntent && $this->signUpOpen()) {
            return $this->askForType($request, $phone, Hash::make((string) $request->input('password')), true);
        }

        // The account is created only after the phone is proven
        if (!$user) {
            $user = User::create([
                'name' => $this->localPhone($phone),
                'email' => $phone . '@example.local',
                'phone_number' => $phone,
                'password' => Hash::make((string) $request->input('password')),
            ]);
            $this->applyReferral($user, $request->session()->get('referral_code'));
        }

        if ($reset) {
            $user->password = Hash::make((string) $request->input('password'));
            $user->password_changed_at = Carbon::now();
            $user->setRememberToken(str()->random(60));   // other remembered devices must sign in again
        }
        $user->phone_verified_at = Carbon::now();
        $user->last_login_at = Carbon::now();
        $user->save();


        Auth::login($user, true);

        return $this->enter($user, (string) ($loginIntent ?: 'client'));
    }

    private function applyReferral(User $user, $code)
    {
        // the code is used once: a later account from the same browser is not counted again
        session()->forget('referral_code');
        if (!$code) {
            return;
        }
        $referrer = User::where('referral_code', $code)->first();
        if (!$referrer || $referrer->id === $user->id) {
            return;
        }
        $user->referred_by_user_id = $referrer->id;
        $user->save();

        Referral::firstOrCreate(
            ['referrer_id' => $referrer->id, 'referred_user_id' => $user->id],
            ['status' => 'converted', 'converted_at' => now()]
        );
    }
}

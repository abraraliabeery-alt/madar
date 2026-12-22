<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Security\FacilitySecuritySetting;
use App\Models\Security\SsoIdentity;
use App\Support\AuditTrail;
use App\Support\FacilityAccess;
use App\Support\Security\OidcClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Company security: require two-factor for the team, and single sign-on with the company's IdP. */
class SecuritySettingsController extends Controller
{
    private function facility()
    {
        $user = Auth::user();
        $facility = $user->facilities()->firstOrFail();
        abort_unless(FacilityAccess::isOwnerLevel($user, $facility) || FacilityAccess::can($user, 'settings.edit'), 403);

        return $facility;
    }

    public function index()
    {
        $facility = $this->facility();
        $settings = FacilitySecuritySetting::for($facility->id);
        $members = DB::table('facility_user')->where('facility_user.facility_id', $facility->id)
            ->join('users', 'users.id', '=', 'facility_user.user_id')
            ->leftJoin('user_two_factor as t', 't.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email', 't.confirmed_at')->orderBy('users.name')->get();
        $linked = SsoIdentity::where('facility_id', $facility->id)->pluck('last_login_at', 'user_id');

        return view('facility.security.index', [
            'facility' => $facility,
            'settings' => $settings,
            'members' => $members,
            'linked' => $linked,
            'callbackUrl' => route('sso.callback'),
            'directUrl' => route('sso.company', $facility->id),
        ]);
    }

    public function update(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'require_two_factor' => 'nullable|boolean',
            'sso_enabled' => 'nullable|boolean',
            'sso_provider' => ['nullable', Rule::in(array_keys(FacilitySecuritySetting::PROVIDERS))],
            'sso_client_id' => 'nullable|string|max:190',
            'sso_client_secret' => 'nullable|string|max:500',
            'sso_tenant' => 'nullable|string|max:190',
            'sso_issuer' => 'nullable|url:https|max:190',
            'sso_domains' => 'nullable|string|max:1000',
            'sso_satisfies_two_factor' => 'nullable|boolean',
        ]);
        $settings = FacilitySecuritySetting::for($facility->id);
        $before = $settings->only(['require_two_factor', 'sso_enabled', 'sso_provider', 'sso_client_id', 'sso_tenant', 'sso_issuer', 'sso_domains', 'sso_satisfies_two_factor']);

        $domains = collect(preg_split('/[\s,،]+/u', strtolower((string) ($data['sso_domains'] ?? ''))))
            ->map(fn ($d) => ltrim(trim($d), '@'))->filter(fn ($d) => preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d))->unique()->values()->all();
        // public mailbox domains can never identify a company
        $public = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'proton.me', 'protonmail.com'];
        if (array_intersect($domains, $public)) {
            return back()->withInput()->withErrors(['sso_domains' => __('لا يمكن استخدام نطاق بريد عام مثل gmail.com؛ أدخل نطاق شركتك.')]);
        }
        $taken = FacilitySecuritySetting::where('facility_id', '!=', $facility->id)->where('sso_enabled', true)->get()
            ->filter(fn ($s) => array_intersect(array_map('strtolower', $s->sso_domains ?? []), $domains))->isNotEmpty();
        if ($taken) {
            return back()->withInput()->withErrors(['sso_domains' => __('أحد هذه النطاقات مسجل لشركة أخرى. تواصل مع إدارة المنصة.')]);
        }

        $settings->fill([
            'require_two_factor' => $request->boolean('require_two_factor'),
            'sso_enabled' => $request->boolean('sso_enabled'),
            'sso_provider' => $data['sso_provider'] ?? null,
            'sso_client_id' => $data['sso_client_id'] ?? null,
            'sso_tenant' => isset($data['sso_tenant']) ? strtolower(trim($data['sso_tenant'])) : null,
            'sso_issuer' => $data['sso_issuer'] ?? null,
            'sso_domains' => $domains,
            'sso_satisfies_two_factor' => $request->boolean('sso_satisfies_two_factor'),
            'updated_by' => Auth::id(),
        ]);
        if (!empty($data['sso_client_secret'])) {
            $settings->sso_client_secret = $data['sso_client_secret'];   // blank keeps the stored one
        }
        if ($settings->sso_enabled && !$settings->ssoReady()) {
            return back()->withInput()->withErrors(['sso_enabled' => __('أكمل بيانات الدخول الموحد قبل تفعيله: المزود، معرف التطبيق، السر، النطاقات، ومعرف المستأجر (Entra) أو نطاق Workspace (Google).')]);
        }
        $settings->save();
        $after = $settings->only(array_keys($before));
        AuditTrail::event($facility->id, FacilitySecuritySetting::class, $settings->id, 'updated', $before, $after + ['client_secret_changed' => !empty($data['sso_client_secret'])]);

        return back()->with('success', __('تم حفظ إعدادات الأمان.'));
    }

    /** Reads the provider's discovery document: confirms the issuer / tenant is right. */
    public function test()
    {
        $facility = $this->facility();
        $settings = FacilitySecuritySetting::for($facility->id);
        try {
            $doc = (new OidcClient($settings))->discovery();

            return back()->with('success', __('تم الاتصال بمزود الهوية: :i', ['i' => $doc['issuer']]));
        } catch (\Throwable $e) {
            return back()->with('error', __('تعذر الوصول لمزود الهوية. راجع معرف المستأجر أو رابط المصدر.'));
        }
    }

    public function unlink(int $user)
    {
        $facility = $this->facility();
        $n = SsoIdentity::where('facility_id', $facility->id)->where('user_id', $user)->delete();
        AuditTrail::event($facility->id, SsoIdentity::class, $user, 'unlinked', null, ['user_id' => $user, 'count' => $n]);

        return back()->with('success', __('تم فك ربط حساب الدخول الموحد.'));
    }
}

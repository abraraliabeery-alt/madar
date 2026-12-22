<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Support\IntegrationManager;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\Mask;
use App\Models\Facility;
use App\Models\Integration\ApiKey;
use App\Models\Integration\ApiRequestLog;
use App\Models\Integration\IntegrationConnection;
use App\Models\Integration\IntegrationLog;
use App\Models\Integration\IntegrationPolicy;
use App\Models\Integration\IntegrationSuspension;
use App\Models\Integration\WebhookEndpoint;
use App\Support\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Platform admin → Integrations: API usage of every company (errors, top consumers),
 * suspend a company's API access or revoke any key, and the platform-wide services
 * configured in .env (masked, read-only, with a connection test).
 */
class AdminIntegrationController extends Controller
{

    public function __construct(private IntegrationRegistry $registry, private IntegrationManager $manager)
    {
        // Until this feature's migrations run, its pages show a notice instead of failing
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':api_keys,webhook_endpoints,integration_connections,integration_logs,integration_suspensions,integration_policies,api_request_logs');
    }

    private function guard(): void
    {
        abort_unless(Auth::user()?->hasRole('admin'), 403);
    }

    public function index(Request $request)
    {
        $this->guard();
        $tab = in_array($request->query('tab'), ['usage', 'platform', 'companies'], true) ? $request->query('tab') : 'usage';
        $days = (int) $request->query('days', 7);
        $days = in_array($days, [1, 7, 30], true) ? $days : 7;
        $since = now()->subDays($days);

        $data = compact('tab', 'days');

        if ($tab === 'usage') {
            $stats = ApiRequestLog::where('created_at', '>=', $since)->whereNotNull('facility_id')
                ->selectRaw('facility_id, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as errors, sum(case when status >= 500 then 1 else 0 end) as server_errors, sum(case when status = 429 then 1 else 0 end) as throttled, avg(duration_ms) as avg_ms, max(created_at) as last_call')
                ->groupBy('facility_id')->orderByDesc('calls')->get();
            $facilityIds = $stats->pluck('facility_id')
                ->merge(ApiKey::whereNull('revoked_at')->distinct()->pluck('facility_id'))
                ->merge(IntegrationSuspension::pluck('facility_id'))
                ->merge(WebhookEndpoint::distinct()->pluck('facility_id'))->unique();
            $data['stats'] = $stats->keyBy('facility_id');
            $data['facilities'] = Facility::whereIn('id', $facilityIds)->get(['id', 'name'])->keyBy('id');
            $data['keyCounts'] = ApiKey::whereIn('facility_id', $facilityIds)->whereNull('revoked_at')
                ->selectRaw('facility_id, count(*) as c')->groupBy('facility_id')->pluck('c', 'facility_id');
            $data['suspensions'] = IntegrationSuspension::with('suspender:id,name')->get()->keyBy('facility_id');
            $data['privateAllowed'] = IntegrationPolicy::where('allow_private_webhooks', true)->pluck('facility_id')->flip();
            $data['topKeys'] = ApiRequestLog::where('created_at', '>=', $since)->whereNotNull('api_key_id')
                ->selectRaw('api_key_id, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as errors')
                ->groupBy('api_key_id')->orderByDesc('calls')->limit(15)->get();
            $data['keys'] = ApiKey::whereIn('id', $data['topKeys']->pluck('api_key_id'))->with('facility:id,name')->get()->keyBy('id');
            $data['totals'] = [
                'calls' => (int) $stats->sum('calls'),
                'errors' => (int) $stats->sum('errors'),
                'companies' => $stats->count(),
                'active_keys' => ApiKey::whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
                'webhooks' => WebhookEndpoint::where('active', true)->count(),
            ];
            $data['allKeys'] = $request->filled('facility')
                ? ApiKey::where('facility_id', (int) $request->query('facility'))->latest()->get()
                : collect();
        }

        if ($tab === 'platform') {
            $data['groups'] = $this->registry->forPlatform();
            $data['checks'] = collect($this->registry->all())->mapWithKeys(fn ($p, $k) => [$k => cache('integrations:platform-check:' . $k)]);
        }

        if ($tab === 'companies') {
            // Which companies connected which provider, and how healthy those connections are
            $data['byProvider'] = IntegrationConnection::whereNotNull('facility_id')
                ->selectRaw("provider, count(*) as total, sum(case when status = 'connected' then 1 else 0 end) as connected, sum(case when status = 'error' then 1 else 0 end) as failing, sum(case when enabled = 1 then 1 else 0 end) as enabled")
                ->groupBy('provider')->get()->keyBy('provider');
            $data['recentErrors'] = IntegrationLog::where('status', 'error')->where('created_at', '>=', $since)
                ->latest('id')->limit(50)->get();
            $data['facilityNames'] = Facility::whereIn('id', $data['recentErrors']->pluck('facility_id')->filter()->unique())->pluck('name', 'id');
            $data['providers'] = $this->registry->all();
        }

        return view('admin.integrations.index', $data);
    }

    /** Mask every secret field of a platform provider for display. */
    public static function maskedPlatform($provider): array
    {
        $values = $provider->platformCredentials();
        $out = [];
        foreach ($provider->credentialSchema() as $f) {
            $v = $values[$f->name] ?? null;
            $out[] = [
                'label' => app()->getLocale() === 'ar' ? $f->labelAr : $f->labelEn,
                'value' => $f->secret ? Mask::secret(is_scalar($v) ? (string) $v : null) : (is_scalar($v) ? (string) $v : null),
                'secret' => $f->secret,
            ];
        }

        return $out;
    }

    public function testPlatform(string $provider)
    {
        $this->guard();
        $p = $this->registry->get($provider);
        abort_unless($p && in_array($p->scope(), ['platform', 'both'], true), 404);
        $result = $this->manager->test($p, null);
        AuditTrail::event(null, 'platform_integration', 0, 'tested', null, ['provider' => $p->key(), 'ok' => $result->ok]);

        return back()->with($result->ok ? 'success' : 'error', $p->name()['en'] . ': ' . $result->message);
    }

    public function suspend(Request $request, int $facility)
    {
        $this->guard();
        $f = Facility::findOrFail($facility);
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        IntegrationSuspension::updateOrCreate(['facility_id' => $f->id], ['reason' => $data['reason'] ?? null, 'suspended_by' => Auth::id()]);
        AuditTrail::event($f->id, IntegrationSuspension::class, $f->id, 'suspended', null, ['api_access' => 'suspended', 'reason' => $data['reason'] ?? null]);

        return back()->with('success', __('أوقف وصول الشركة للواجهة البرمجية') . ': ' . $f->name);
    }

    public function unsuspend(int $facility)
    {
        $this->guard();
        $f = Facility::findOrFail($facility);
        IntegrationSuspension::where('facility_id', $f->id)->delete();
        AuditTrail::event($f->id, IntegrationSuspension::class, $f->id, 'unsuspended', ['api_access' => 'suspended'], ['api_access' => 'active']);

        return back()->with('success', __('أعيد وصول الشركة للواجهة البرمجية') . ': ' . $f->name);
    }

    /** On-prem enterprise customers: let this company's webhooks reach private-network addresses. Off by default. */
    public function privateWebhooks(Request $request, int $facility)
    {
        $this->guard();
        $f = Facility::findOrFail($facility);
        $allow = $request->boolean('allow');
        $policy = IntegrationPolicy::firstOrNew(['facility_id' => $f->id]);
        $before = (bool) $policy->allow_private_webhooks;
        $policy->fill(['allow_private_webhooks' => $allow, 'updated_by' => Auth::id()])->save();
        AuditTrail::event($f->id, IntegrationPolicy::class, $policy->id, 'updated', ['allow_private_webhooks' => $before], ['allow_private_webhooks' => $allow]);

        return back()->with('success', ($allow ? __('سمح بعناوين الشبكة الداخلية لـ Webhooks') : __('أعيد منع عناوين الشبكة الداخلية')) . ': ' . $f->name);
    }

    public function revokeKey(int $key)
    {
        $this->guard();
        $k = ApiKey::findOrFail($key);
        $k->revoke(Auth::id());
        AuditTrail::event($k->facility_id, ApiKey::class, $k->id, 'revoked', ['status' => 'active'], ['status' => 'revoked', 'prefix' => $k->prefix, 'by' => 'platform_admin']);

        return back()->with('success', __('تم إلغاء المفتاح') . ' ' . $k->prefix);
    }
}

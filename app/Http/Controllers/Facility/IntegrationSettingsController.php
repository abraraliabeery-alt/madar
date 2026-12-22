<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Integrations\Contracts\HasActions;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\IntegrationManager;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\Mask;
use App\Jobs\DeliverWebhook;
use App\Models\Integration\ApiKey;
use App\Models\Integration\ApiRequestLog;
use App\Models\Integration\IntegrationConnection;
use App\Models\Integration\IntegrationLog;
use App\Models\Integration\IntegrationSuspension;
use App\Models\Integration\WebhookDelivery;
use App\Models\Integration\WebhookEndpoint;
use App\Support\AuditTrail;
use App\Support\FacilityAccess;
use App\Support\Integration\Webhooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Company → Integrations hub: API keys, webhooks, external connections, call log.
 * Owner/admin or the integrations.manage permission; everything is limited to the user's company.
 */
class IntegrationSettingsController extends Controller
{

    public const TABS = ['keys', 'webhooks', 'connections', 'logs'];

    public function __construct(private IntegrationRegistry $registry, private IntegrationManager $manager)
    {
        // Until this feature's migrations run, its pages show a notice instead of failing
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':api_keys,webhook_endpoints,integration_connections,integration_logs,integration_suspensions,integration_policies,api_request_logs');
    }

    private function facility()
    {
        $user = Auth::user();
        $facility = $user->facilities()->firstOrFail();
        abort_unless(FacilityAccess::isOwnerLevel($user, $facility) || FacilityAccess::can($user, 'integrations.manage'), 403, __('إدارة الربط البرمجي لمالك المنشأة ومن لديه صلاحية إدارة التكاملات فقط.'));

        return $facility;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'keys';
        $data = ['facility' => $facility, 'tab' => $tab, 'suspended' => IntegrationSuspension::where('facility_id', $facility->id)->first()];

        $data['keys'] = ApiKey::where('facility_id', $facility->id)->with('creator:id,name')->latest()->get();
        $data['usage'] = ApiRequestLog::where('facility_id', $facility->id)->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('api_key_id, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as errors, sum(case when status = 429 then 1 else 0 end) as throttled, avg(duration_ms) as avg_ms')
            ->groupBy('api_key_id')->get()->keyBy('api_key_id');

        if ($tab === 'webhooks') {
            $data['endpoints'] = WebhookEndpoint::where('facility_id', $facility->id)->latest()->get();
            $data['lastDelivery'] = WebhookDelivery::where('facility_id', $facility->id)
                ->whereIn('id', WebhookDelivery::where('facility_id', $facility->id)->selectRaw('max(id)')->groupBy('webhook_endpoint_id'))
                ->get()->keyBy('webhook_endpoint_id');
            $data['deliveries'] = WebhookDelivery::where('facility_id', $facility->id)->with('endpoint:id,url')->latest('id')->limit(50)->get();
        }

        if ($tab === 'connections') {
            $data['groups'] = $this->registry->forCompanies();
            $data['connections'] = IntegrationConnection::where('facility_id', $facility->id)->get()->keyBy('provider');
        }

        if ($tab === 'logs') {
            $f = $request->validate([
                'source' => 'nullable|in:api,integrations',
                'key' => 'nullable|integer',
                'route' => 'nullable|string|max:191',
                'provider' => 'nullable|string|max:60',
                'status' => 'nullable|in:2xx,4xx,5xx,429,ok,error',
                'from' => 'nullable|date',
                'to' => 'nullable|date',
            ]);
            $data['filters'] = $f;
            if (($f['source'] ?? 'api') === 'integrations') {
                $q = IntegrationLog::where('facility_id', $facility->id)
                    ->when($f['provider'] ?? null, fn ($q, $v) => $q->where('provider', $v))
                    ->when(in_array($f['status'] ?? null, ['ok', 'error'], true), fn ($q) => $q->where('status', $f['status']));
            } else {
                $q = ApiRequestLog::where('facility_id', $facility->id)
                    ->when($f['key'] ?? null, fn ($q, $v) => $q->where('api_key_id', $v))
                    ->when($f['route'] ?? null, fn ($q, $v) => $q->where('route', 'like', '%' . addcslashes($v, '%_') . '%'))
                    ->when(($f['status'] ?? null) === '2xx', fn ($q) => $q->whereBetween('status', [200, 299]))
                    ->when(($f['status'] ?? null) === '4xx', fn ($q) => $q->whereBetween('status', [400, 499]))
                    ->when(($f['status'] ?? null) === '5xx', fn ($q) => $q->where('status', '>=', 500))
                    ->when(($f['status'] ?? null) === '429', fn ($q) => $q->where('status', 429));
            }
            $q->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
              ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', \Illuminate\Support\Carbon::parse($v)->addDay()));
            $data['logs'] = $q->orderByDesc('id')->paginate(50)->withQueryString();
            $data['providers'] = $this->registry->all();
        }

        return view('facility.integrations.index', $data);
    }

    public function docs()
    {
        $this->facility();

        return view('facility.integrations.docs', [
            'scopes' => ApiKey::SCOPES,
            'events' => WebhookEndpoint::EVENTS,
            'baseUrl' => url('/api/integration/v1'),
        ]);
    }

    // ------------------------------------------------------------------ API keys

    public function storeKey(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'scopes' => 'required|array|min:1',
            'scopes.*' => ['string', Rule::in(array_keys(ApiKey::SCOPES))],
            'expires_at' => 'nullable|date|after:today',
            'rate_limit_per_minute' => 'nullable|integer|min:10|max:6000',
        ]);

        [$key, $token] = ApiKey::issue(
            $facility->id, $data['name'], $data['scopes'], Auth::id(),
            !empty($data['expires_at']) ? \Illuminate\Support\Carbon::parse($data['expires_at'])->endOfDay() : null,
            (int) ($data['rate_limit_per_minute'] ?? 120)
        );
        AuditTrail::event($facility->id, ApiKey::class, $key->id, 'created', null, [
            'name' => $key->name, 'prefix' => $key->prefix, 'scopes' => $key->scopes,
            'expires_at' => $key->expires_at?->toDateString(), 'rate_limit_per_minute' => $key->rate_limit_per_minute,
        ]);

        // Shown once on the next page, never stored in plain text
        return redirect()->route('facility.integrations.index', ['tab' => 'keys'])
            ->with('new_api_token', $token)
            ->with('success', __('تم إنشاء المفتاح. انسخه الآن، لن يظهر مرة أخرى.'));
    }

    public function revokeKey($id)
    {
        $facility = $this->facility();
        $key = ApiKey::where('facility_id', $facility->id)->findOrFail($id);
        $key->revoke(Auth::id());
        AuditTrail::event($facility->id, ApiKey::class, $key->id, 'revoked', ['status' => 'active'], ['status' => 'revoked', 'prefix' => $key->prefix]);

        return back()->with('success', __('تم إلغاء المفتاح') . ' ' . $key->prefix);
    }

    // ------------------------------------------------------------------ webhooks

    public function storeEndpoint(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048', app()->environment(['local', 'testing']) ? 'starts_with:http://,https://' : 'starts_with:https://'],
            'events' => 'required|array|min:1',
            'events.*' => ['string', Rule::in(array_keys(WebhookEndpoint::EVENTS))],
        ]);
        if (!Webhooks::urlIsAllowed($data['url'], $facility->id)) {
            return back()->withInput()->with('error', __('العنوان غير مسموح: يجب أن يكون عنوان https عاما وليس عنوانا داخليا.'));
        }

        $secret = WebhookEndpoint::newSecret();
        $endpoint = WebhookEndpoint::create([
            'facility_id' => $facility->id,
            'url' => $data['url'],
            'secret' => $secret,
            'events' => array_values($data['events']),
            'active' => true,
            'created_by' => Auth::id(),
        ]);
        AuditTrail::event($facility->id, WebhookEndpoint::class, $endpoint->id, 'created', null, ['url' => $endpoint->url, 'events' => $endpoint->events]);

        return redirect()->route('facility.integrations.index', ['tab' => 'webhooks'])
            ->with('new_webhook_secret', $secret)
            ->with('success', __('تمت إضافة نقطة الاستقبال. انسخ مفتاح التوقيع الآن، لن يظهر مرة أخرى.'));
    }

    public function updateEndpoint(Request $request, $id)
    {
        $facility = $this->facility();
        $endpoint = WebhookEndpoint::where('facility_id', $facility->id)->findOrFail($id);
        $data = $request->validate([
            'events' => 'nullable|array|min:1',
            'events.*' => ['string', Rule::in(array_keys(WebhookEndpoint::EVENTS))],
            'active' => 'nullable|boolean',
        ]);

        $old = ['events' => $endpoint->events, 'active' => $endpoint->active];
        $fill = [];
        if (isset($data['events'])) {
            $fill['events'] = array_values($data['events']);
        }
        if (array_key_exists('active', $data) && $data['active'] !== null) {
            $fill['active'] = (bool) $data['active'];
            if ($fill['active']) {
                $fill += ['consecutive_failures' => 0, 'disabled_at' => null, 'disabled_reason' => null];
            }
        }
        $endpoint->forceFill($fill)->save();
        AuditTrail::event($facility->id, WebhookEndpoint::class, $endpoint->id, 'updated', $old, ['events' => $endpoint->events, 'active' => $endpoint->active]);

        return back()->with('success', __('تم تحديث نقطة الاستقبال'));
    }

    public function rotateSecret($id)
    {
        $facility = $this->facility();
        $endpoint = WebhookEndpoint::where('facility_id', $facility->id)->findOrFail($id);
        $secret = WebhookEndpoint::newSecret();
        $endpoint->forceFill(['secret' => $secret])->save();
        AuditTrail::event($facility->id, WebhookEndpoint::class, $endpoint->id, 'rotated', null, ['secret' => Mask::secret($secret)]);

        return back()->with('new_webhook_secret', $secret)->with('success', __('تم تغيير مفتاح التوقيع. حدث نظامك بالمفتاح الجديد.'));
    }

    public function destroyEndpoint($id)
    {
        $facility = $this->facility();
        $endpoint = WebhookEndpoint::where('facility_id', $facility->id)->findOrFail($id);
        AuditTrail::event($facility->id, WebhookEndpoint::class, $endpoint->id, 'deleted', ['url' => $endpoint->url, 'events' => $endpoint->events]);
        $endpoint->delete();

        return back()->with('success', __('تم حذف نقطة الاستقبال'));
    }

    /** Send a delivery again now (one attempt, whatever its state). */
    public function resendDelivery($id)
    {
        $facility = $this->facility();
        $delivery = WebhookDelivery::where('facility_id', $facility->id)->findOrFail($id);
        $delivery->forceFill(['status' => 'pending', 'next_attempt_at' => null])->save();
        DeliverWebhook::dispatch($delivery->id, true);

        return back()->with('success', __('أعيد إرسال الحدث') . ' #' . $delivery->id);
    }

    // ------------------------------------------------------------------ external connections

    private function companyProvider(string $key)
    {
        $provider = $this->registry->get($key);
        abort_unless($provider && in_array($provider->scope(), ['company', 'both'], true), 404);

        return $provider;
    }

    public function showConnection(string $provider)
    {
        $facility = $this->facility();
        $p = $this->companyProvider($provider);
        $connection = IntegrationConnection::where('facility_id', $facility->id)->where('provider', $p->key())->first();
        $logs = IntegrationLog::where('facility_id', $facility->id)->where('provider', $p->key())->latest('id')->limit(20)->get();

        return view('facility.integrations.connection', [
            'provider' => $p,
            'connection' => $connection,
            'masked' => $connection?->maskedCredentials() ?? [],
            'values' => $connection ? (array) $connection->credentials : [],
            'logs' => $logs,
        ]);
    }

    public function saveConnection(Request $request, string $provider)
    {
        $facility = $this->facility();
        $p = $this->companyProvider($provider);
        abort_if($p->availability() !== 'available', 422, __('هذا التكامل غير متاح بعد'));
        $this->manager->save($p, $facility->id, $request->except(['_token', '_method']), Auth::id());

        return redirect()->route('facility.integrations.connections.show', $p->key())->with('success', __('تم حفظ الإعدادات. اضغط "اختبار الاتصال" للتأكد.'));
    }

    public function testConnection(string $provider)
    {
        $facility = $this->facility();
        $p = $this->companyProvider($provider);
        $connection = IntegrationConnection::where('facility_id', $facility->id)->where('provider', $p->key())->first();
        if (!$connection) {
            // Providers with nothing to enter (e.g. Mudad) can be tested straight away
            $connection = $p->credentialSchema() === [] ? $this->manager->save($p, $facility->id, [], Auth::id()) : null;
        }
        if (!$connection) {
            return back()->with('error', __('احفظ الإعدادات أولا.'));
        }
        $result = $this->manager->test($p, $connection);

        return back()->with($result->ok ? 'success' : 'error', ($result->ok ? __('نجح الاتصال') : __('فشل الاتصال')) . ': ' . $result->message);
    }

    public function toggleConnection(Request $request, string $provider)
    {
        $facility = $this->facility();
        $p = $this->companyProvider($provider);
        $connection = IntegrationConnection::where('facility_id', $facility->id)->where('provider', $p->key())->firstOrFail();
        $this->manager->setEnabled($connection, $request->boolean('enabled'), Auth::id());

        return back()->with('success', $connection->enabled ? __('تم تفعيل التكامل') : __('تم إيقاف التكامل'));
    }

    public function runAction(Request $request, string $provider, string $action)
    {
        $facility = $this->facility();
        $p = $this->companyProvider($provider);
        abort_unless($p instanceof HasActions && array_key_exists($action, $p->actions()), 404);
        $connection = IntegrationConnection::where('facility_id', $facility->id)->where('provider', $p->key())->firstOrFail();
        $input = $request->validate(['to' => 'nullable|string|max:255']);
        $result = $p->runAction(ConnectionContext::forConnection($connection, $p), $action, $input);

        return back()->with($result->ok ? 'success' : 'error', $result->message);
    }
}

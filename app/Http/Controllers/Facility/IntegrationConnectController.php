<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Integrations\Contracts\AccountingSource;
use App\Integrations\Contracts\CloudDrive;
use App\Integrations\Contracts\UsesOAuth;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\OAuthTokens;
use App\Models\Integration\IntegrationConnection;
use App\Support\AuditTrail;
use App\Support\DataImport\DataImporter;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * The parts of a company connection beyond "save settings / test": signing in at the service (OAuth),
 * pulling data from an accounting system into the migration wizard, and cloud-drive sync / backup.
 */
class IntegrationConnectController extends Controller
{

    private const STATE_KEY = 'integration_oauth';

    public function __construct(private IntegrationRegistry $registry)
    {
        // Until this feature's migrations run, its pages show a notice instead of failing
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':integration_connections,integration_logs,import_batches,cloud_sync_items');
    }

    private function facility()
    {
        $user = Auth::user();
        $facility = $user->facilities()->firstOrFail();
        abort_unless(FacilityAccess::isOwnerLevel($user, $facility) || FacilityAccess::can($user, 'settings.edit'), 403);

        return $facility;
    }

    private function connection(int $facilityId, string $provider): array
    {
        $p = $this->registry->get($provider);
        abort_unless($p && in_array($p->scope(), ['company', 'both'], true) && $p->availability() === 'available', 404);
        $c = IntegrationConnection::where('facility_id', $facilityId)->where('provider', $p->key())->first();

        return [$p, $c];
    }

    public static function redirectUri(): string
    {
        return route('facility.integrations.oauth.callback');
    }

    public function connect(string $provider)
    {
        $facility = $this->facility();
        [$p, $c] = $this->connection($facility->id, $provider);
        abort_unless($p instanceof UsesOAuth, 404);
        $ctx = $c ? ConnectionContext::forConnection($c, $p) : null;
        if (!$ctx || blank($ctx->get('client_id')) || blank($ctx->get('client_secret'))) {
            return back()->with('error', __('أدخل Client ID وClient Secret واحفظها أولا.'));
        }
        $state = Str::random(40);
        $verifier = Str::random(64);
        session([self::STATE_KEY => ['state' => $state, 'verifier' => $verifier, 'provider' => $p->key(), 'facility' => $facility->id, 'at' => time()]]);

        return redirect()->away(OAuthTokens::authorizeUrl($ctx, self::redirectUri(), $state, $verifier));
    }

    public function callback(Request $request)
    {
        $facility = $this->facility();
        $saved = session()->pull(self::STATE_KEY);
        if (!is_array($saved) || !hash_equals((string) $saved['state'], (string) $request->query('state')) || (int) $saved['facility'] !== (int) $facility->id || time() - (int) $saved['at'] > 900) {
            return redirect()->route('facility.integrations.index')->with('error', __('انتهت صلاحية طلب الربط أو لا يخصك؛ أعد المحاولة.'));
        }
        [$p, $c] = $this->connection($facility->id, $saved['provider']);
        $back = redirect()->route('facility.integrations.connections.show', $p->key());
        if ($request->filled('error') || !$request->filled('code') || !$c) {
            return $back->with('error', __('لم يكتمل الربط: ') . mb_substr((string) ($request->query('error_description') ?: $request->query('error') ?: 'no code'), 0, 150));
        }
        $ctx = ConnectionContext::forConnection($c, $p);
        if ($err = OAuthTokens::complete($ctx, (string) $request->query('code'), self::redirectUri(), $saved['verifier'], $request->query())) {
            return $back->with('error', __('لم يكتمل الربط: ') . $err);
        }
        AuditTrail::event($facility->id, IntegrationConnection::class, $c->id, 'updated', null, ['provider' => $p->key(), 'oauth' => 'connected']);

        return $back->with('success', __('تم ربط الحساب. اضغط "اختبار الاتصال" للتأكد.'));
    }

    public function disconnect(string $provider)
    {
        $facility = $this->facility();
        [$p, $c] = $this->connection($facility->id, $provider);
        abort_unless($p instanceof UsesOAuth && $c, 404);
        OAuthTokens::disconnect($c);
        AuditTrail::event($facility->id, IntegrationConnection::class, $c->id, 'updated', null, ['provider' => $p->key(), 'oauth' => 'disconnected']);

        return back()->with('success', __('تم فصل الحساب.'));
    }

    /** Pull one kind of data and open it in the migration wizard (nothing is saved until committed there). */
    public function import(string $provider, string $entity)
    {
        $facility = $this->facility();
        [$p, $c] = $this->connection($facility->id, $provider);
        abort_unless($p instanceof AccountingSource && $c && in_array($entity, $p->importable(), true), 404);
        try {
            $rows = $p->fetch(ConnectionContext::forConnection($c, $p), $entity);
            $token = DataImporter::stash($facility->id, (int) Auth::id(), $entity, $rows, $p->name()[app()->getLocale() === 'ar' ? 'ar' : 'en']);
        } catch (\Throwable $e) {
            return back()->with('error', __('تعذر جلب البيانات: ') . mb_substr($e->getMessage(), 0, 200));
        }

        return redirect()->route('facility.data-import.map', $token);
    }

    public function cloudSync(Request $request, string $provider)
    {
        $facility = $this->facility();
        [$p, $c] = $this->connection($facility->id, $provider);
        abort_unless($p instanceof CloudDrive && $c && $c->enabled, 404);
        $what = $request->validate(['what' => 'required|in:documents,backup'])['what'];
        if ($what === 'backup') {
            \App\Jobs\Cloud\BackupCompanyToCloud::dispatch($c->id);
        } else {
            \App\Jobs\Cloud\SyncProjectDocumentsToCloud::dispatch($c->id);
        }
        AuditTrail::event($facility->id, IntegrationConnection::class, $c->id, 'updated', null, ['provider' => $p->key(), 'cloud' => $what]);

        return back()->with('success', $what === 'backup' ? __('بدأ النسخ الاحتياطي في الخلفية.') : __('بدأت مزامنة مستندات المشاريع في الخلفية.'));
    }
}

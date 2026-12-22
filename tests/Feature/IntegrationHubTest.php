<?php

namespace Tests\Feature;

use App\Integrations\Contracts\IntegrationProvider;
use App\Integrations\Providers\MudadWpsProvider;
use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\IntegrationManager;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\Redactor;
use App\Integrations\Support\TestResult;
use App\Mail\IntegrationTestMail;
use App\Models\Facility;
use App\Models\FacilityWpsSetting;
use App\Models\Integration\ApiKey;
use App\Models\Integration\IntegrationConnection;
use App\Models\Integration\IntegrationLog;
use App\Models\Integration\IntegrationSuspension;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IntegrationHubTest extends TestCase
{
    use RefreshDatabase;

    private function company(): array
    {
        $owner = $this->makeFacilityUser();
        $facility = $owner->facilities()->first();
        $facility->forceFill(['owner_user_id' => $owner->id])->save();

        return [$owner, $facility];
    }

    private function member(Facility $facility, array $permissions): User
    {
        FacilityAccess::ensureCatalog();
        $role = Role::create(['facility_id' => $facility->id, 'name' => 'R' . uniqid(), 'is_active' => true]);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', $permissions)->pluck('id'));
        $user = $this->makeUser('member');
        $user->facilities()->attach($facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $user->id, 'facility_id' => $facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        FacilityAccess::flush();

        return $user;
    }

    private function manager(): IntegrationManager
    {
        return app(IntegrationManager::class);
    }

    private function provider(string $key): IntegrationProvider
    {
        return app(IntegrationRegistry::class)->get($key);
    }

    // ---- company hub: gating, token shown once, audit ----

    public function test_owner_opens_hub_and_member_needs_permission(): void
    {
        [$owner, $facility] = $this->company();
        $this->actingAs($owner)->get(route('facility.integrations.index'))->assertOk();

        $plain = $this->member($facility, ['invoices.view']);
        $res = $this->actingAs($plain)->get(route('facility.integrations.index'));
        $this->assertContains($res->status(), [302, 403]);

        $allowed = $this->member($facility, ['integrations.manage']);
        $this->actingAs($allowed)->get(route('facility.integrations.index'))->assertOk();
        foreach (['keys', 'webhooks', 'connections', 'logs'] as $tab) {
            $this->actingAs($allowed)->get(route('facility.integrations.index', ['tab' => $tab]))->assertOk();
        }
    }

    public function test_new_key_token_is_shown_once_and_audited_without_secret(): void
    {
        [$owner, $facility] = $this->company();
        $res = $this->actingAs($owner)->post(route('facility.integrations.keys.store'), ['name' => 'SAP', 'scopes' => ['invoices:read']]);
        $token = session('new_api_token');
        $this->assertStringStartsWith('mdr_', $token);
        $res->assertRedirect();

        $this->actingAs($owner)->get(route('facility.integrations.index', ['tab' => 'keys']))->assertOk()->assertSee($token);
        $this->actingAs($owner)->get(route('facility.integrations.index', ['tab' => 'keys']))->assertOk()->assertDontSee($token);

        $key = ApiKey::where('facility_id', $facility->id)->firstOrFail();
        $audit = DB::table('audit_logs')->where('auditable_type', ApiKey::class)->where('auditable_id', $key->id)->where('event', 'created')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($token, (string) $audit->new_values);

        $this->actingAs($owner)->post(route('facility.integrations.keys.revoke', $key->id))->assertRedirect();
        $this->assertTrue($key->fresh()->isRevoked());
        $this->assertTrue(DB::table('audit_logs')->where('auditable_type', ApiKey::class)->where('auditable_id', $key->id)->where('event', 'revoked')->exists());
    }

    public function test_company_cannot_revoke_another_companys_key(): void
    {
        [$ownerA] = $this->company();
        [$ownerB, $b] = $this->company();
        [$key] = ApiKey::issue($b->id, 'B', ['invoices:read'], $ownerB->id);

        $this->assertNotSame(302, $this->actingAs($ownerA)->post(route('facility.integrations.keys.revoke', $key->id))->status());
        $this->assertFalse($key->fresh()->isRevoked());
    }

    public function test_webhook_secret_is_encrypted_and_audit_has_no_secret(): void
    {
        [$owner, $facility] = $this->company();
        $this->actingAs($owner)->post(route('facility.integrations.webhooks.store'), ['url' => 'https://erp.example.com/h', 'events' => ['invoice.created']])->assertRedirect();
        $secret = session('new_webhook_secret');
        $this->assertNotEmpty($secret);

        $raw = DB::table('webhook_endpoints')->where('facility_id', $facility->id)->value('secret');
        $this->assertNotSame($secret, $raw);
        $this->assertFalse(DB::table('audit_logs')->where('facility_id', $facility->id)->where('new_values', 'like', '%' . $secret . '%')->exists());
    }

    // ---- registry, schema, encryption, redaction ----

    public function test_registry_discovers_providers_and_accepts_new_ones(): void
    {
        $registry = app(IntegrationRegistry::class);
        foreach (['smtp_email', 'unifonic_sms', 'whatsapp_ultramsg', 's3_storage', 'fatora_einvoice', 'mudad_wps', 'zatca_fatoora', 'moyasar', 'google_maps'] as $key) {
            $this->assertNotNull($registry->get($key), $key);
        }
        $this->assertTrue($registry->forCompanies()->flatten()->contains(fn ($p) => $p->key() === 'mudad_wps'));
        $this->assertFalse($registry->forCompanies()->flatten()->contains(fn ($p) => $p->key() === 'moyasar'));

        $registry->register(FakeTestProvider::class);
        $this->assertNotNull($registry->get('fake_test'));
    }

    public function test_schema_validation_and_blank_secret_keeps_stored_value(): void
    {
        [$owner, $facility] = $this->company();
        $p = $this->provider('fatora_einvoice');

        try {
            $this->manager()->save($p, $facility->id, ['base_url' => 'not a url']);
            $this->fail('Expected validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('api_key', $e->errors());
        }

        $conn = $this->manager()->save($p, $facility->id, ['base_url' => 'https://api.fatora.test/v1', 'api_key' => 'sk_live_supersecret_9876']);
        $this->manager()->save($p, $facility->id, ['base_url' => 'https://api.fatora.test/v2', 'api_key' => '']);
        $conn->refresh();
        $this->assertSame('sk_live_supersecret_9876', $conn->credentials['api_key']);
        $this->assertSame('https://api.fatora.test/v2', $conn->credentials['base_url']);

        $raw = DB::table('integration_connections')->where('id', $conn->id)->value('credentials');
        $this->assertStringNotContainsString('supersecret', $raw);
        $masked = collect($conn->maskedCredentials())->flatten()->implode(' ');
        $this->assertStringNotContainsString('supersecret', $masked);
        $this->assertStringContainsString('9876', $masked);

        $audits = DB::table('audit_logs')->where('auditable_type', IntegrationConnection::class)->pluck('new_values')->implode(' ');
        $this->assertStringNotContainsString('supersecret', $audits);
        $this->assertStringContainsString('api_key', $audits);  // field name only
    }

    public function test_redactor_scrubs_keys_values_and_headers(): void
    {
        $out = Redactor::summary(['password' => 'p@ss', 'nested' => ['AppSid' => 'abc'], 'note' => 'token=xyz123&x=1 Bearer eyJabc.def', 'msg' => 'uses SECRETVALUE1'], ['SECRETVALUE1']);
        foreach (['p@ss', 'abc"', 'xyz123', 'eyJabc', 'SECRETVALUE1'] as $leak) {
            $this->assertStringNotContainsString($leak, $out);
        }
        $this->assertStringContainsString('x=1', $out);
    }

    public function test_http_wrapper_retries_and_logs_redacted(): void
    {
        Http::fakeSequence()->push('boom', 500)->push(['status' => 'authenticated'], 200);
        [$owner, $facility] = $this->company();
        $p = $this->provider('whatsapp_ultramsg');
        $conn = $this->manager()->save($p, $facility->id, ['base_url' => 'https://api.ultramsg.test', 'instance_id' => 'instance1', 'token' => 'wa_token_abcdef123']);

        $result = $this->manager()->test($p, $conn);
        $this->assertTrue($result->ok, $result->message);
        Http::assertSentCount(2);

        $log = IntegrationLog::where('integration_connection_id', $conn->id)->latest('id')->firstOrFail();
        $this->assertSame(2, (int) $log->attempts);
        $this->assertSame($facility->id, (int) $log->facility_id);
        $this->assertStringNotContainsString('wa_token_abcdef123', json_encode($log->getAttributes()));
        $this->assertSame('connected', $conn->fresh()->status);
    }

    public function test_connections_are_isolated_per_company(): void
    {
        [$ownerA, $a] = $this->company();
        [$ownerB, $b] = $this->company();
        $this->manager()->save($this->provider('fatora_einvoice'), $a->id, ['api_key' => 'company_a_key_1111']);

        $this->actingAs($ownerB)->get(route('facility.integrations.connections.show', 'fatora_einvoice'))->assertOk()->assertDontSee('1111');
        $this->assertSame(1, IntegrationConnection::count());
        $this->actingAs($ownerA)->get(route('facility.integrations.connections.show', 'fatora_einvoice'))->assertOk()->assertSee('1111')->assertDontSee('company_a_key');
    }

    // ---- each provider's test ----

    public function test_smtp_provider_sends_test_mail(): void
    {
        Mail::fake();
        [, $facility] = $this->company();
        $p = $this->provider('smtp_email');
        $conn = $this->manager()->save($p, $facility->id, ['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'u', 'password' => 'smtp_pass_123', 'from_address' => 'noreply@example.com', 'test_recipient' => 'ops@example.com']);

        $this->assertTrue($this->manager()->test($p, $conn)->ok);
        Mail::assertSent(IntegrationTestMail::class, fn ($m) => $m->hasTo('ops@example.com'));
    }

    public function test_unifonic_and_fatora_providers(): void
    {
        Http::fake([
            'api.unifonic.test/*' => Http::response(['success' => true, 'data' => ['Balance' => '10']], 200),
            'api.fatora.test/*' => Http::response(['message' => 'Unauthorized'], 401),
        ]);
        [, $facility] = $this->company();

        $u = $this->provider('unifonic_sms');
        $uc = $this->manager()->save($u, $facility->id, ['base_url' => 'https://api.unifonic.test', 'app_sid' => 'APPSID_SECRET_1', 'sender_id' => 'Madar']);
        $this->assertTrue($this->manager()->test($u, $uc)->ok);

        $f = $this->provider('fatora_einvoice');
        $fc = $this->manager()->save($f, $facility->id, ['base_url' => 'https://api.fatora.test/v1', 'api_key' => 'fatora_secret_key']);
        $this->assertFalse($this->manager()->test($f, $fc)->ok);
        $this->assertSame('error', $fc->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.fatora.test') && $r->hasHeader('Authorization', 'Bearer fatora_secret_key'));

        $logs = IntegrationLog::where('facility_id', $facility->id)->get()->map->getAttributes()->toJson();
        $this->assertStringNotContainsString('APPSID_SECRET_1', $logs);
        $this->assertStringNotContainsString('fatora_secret_key', $logs);
    }

    public function test_s3_provider_round_trip(): void
    {
        [, $facility] = $this->company();
        $p = $this->provider('s3_storage');
        $conn = $this->manager()->save($p, $facility->id, ['key' => 'AKIA1', 'secret' => 's3_secret_value', 'region' => 'me-south-1', 'bucket' => 'b']);
        Storage::fake('integration_s3_' . $conn->id);

        $result = $this->manager()->test($p, $conn);
        $this->assertTrue($result->ok, $result->message);
        $this->assertSame([], Storage::disk('integration_s3_' . $conn->id)->allFiles());
    }

    public function test_mudad_validates_settings_and_builds_sample(): void
    {
        [$owner, $facility] = $this->company();
        $p = $this->provider('mudad_wps');
        $conn = $this->manager()->connectionFor($facility->id, 'mudad_wps');
        $conn->forceFill(['enabled' => true, 'credentials' => []])->save();

        FacilityWpsSetting::create(['facility_id' => $facility->id, 'mol_establishment_number' => '1-123456', 'iban' => 'SA0000000000000000000000']);
        $this->assertFalse($this->manager()->test($p, $conn)->ok);

        FacilityWpsSetting::where('facility_id', $facility->id)->update(['iban' => 'SA0380000000608010167519']);
        $this->assertTrue(MudadWpsProvider::validIban('SA0380000000608010167519'));
        $result = $this->manager()->test($p, $conn);
        $this->assertTrue($result->ok, $result->message);
    }

    public function test_zatca_is_coming_soon(): void
    {
        [, $facility] = $this->company();
        $p = $this->provider('zatca_fatoora');
        $this->assertNotSame('available', $p->availability());
        $this->assertFalse($this->manager()->test($p, $this->manager()->connectionFor($facility->id, 'zatca_fatoora'))->ok);
    }

    // ---- platform admin ----

    public function test_admin_hub_is_admin_only(): void
    {
        [$owner] = $this->company();
        $res = $this->actingAs($owner)->get(route('admin.integrations.index'));
        $this->assertContains($res->status(), [302, 403]);

        $admin = $this->makeUser('admin');
        foreach (['usage', 'platform', 'companies'] as $tab) {
            $this->actingAs($admin)->get(route('admin.integrations.index', ['tab' => $tab]))->assertOk();
        }
    }

    public function test_admin_platform_tab_masks_env_secrets_and_tests_connection(): void
    {
        config(['services.google_maps.key' => 'AIzaPlatformSecretKey7788', 'services.google.maps_api_key' => 'AIzaPlatformSecretKey7788']);
        Http::fake(['*' => Http::response(['status' => 'OK', 'results' => []], 200)]);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.integrations.index', ['tab' => 'platform']))->assertOk()->assertDontSee('AIzaPlatformSecretKey');

        $this->actingAs($admin)->post(route('admin.integrations.platform.test', 'google_maps'))->assertRedirect();
        $this->assertNotNull(cache('integrations:platform-check:google_maps'));
    }

    public function test_admin_suspends_company_and_revokes_any_key_with_audit(): void
    {
        [$owner, $facility] = $this->company();
        [$key, $token] = ApiKey::issue($facility->id, 'ERP', ['invoices:read'], $owner->id);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin.integrations.suspend', $facility->id), ['reason' => 'abuse'])->assertRedirect();
        $this->assertTrue(IntegrationSuspension::where('facility_id', $facility->id)->exists());
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/integration/v1/me')->assertStatus(403);

        $this->actingAs($admin)->post(route('admin.integrations.unsuspend', $facility->id))->assertRedirect();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/integration/v1/me')->assertOk();

        $this->actingAs($admin)->post(route('admin.integrations.keys.revoke', $key->id))->assertRedirect();
        $this->assertTrue($key->fresh()->isRevoked());

        $events = DB::table('audit_logs')->where('facility_id', $facility->id)->pluck('event')->all();
        foreach (['suspended', 'unsuspended', 'revoked'] as $e) {
            $this->assertContains($e, $events);
        }
        $this->assertFalse(DB::table('audit_logs')->where('new_values', 'like', '%' . $token . '%')->exists());

        $this->assertNotSame(302, $this->actingAs($owner)->post(route('admin.integrations.suspend', $facility->id))->status() === 302 && IntegrationSuspension::where('facility_id', $facility->id)->exists() ? 302 : 0);
    }
}

class FakeTestProvider extends AbstractProvider
{
    public function key(): string
    {
        return 'fake_test';
    }

    public function name(): array
    {
        return ['ar' => 'تجربة', 'en' => 'Fake'];
    }

    public function category(): string
    {
        return 'messaging';
    }

    public function scope(): string
    {
        return 'company';
    }

    public function credentialSchema(): array
    {
        return [Field::secret('token', 'رمز', 'Token')->required()];
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        return TestResult::ok('fine');
    }
}

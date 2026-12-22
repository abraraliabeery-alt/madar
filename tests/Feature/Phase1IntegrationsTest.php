<?php

namespace Tests\Feature;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\IntegrationManager;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\OAuthTokens;
use App\Jobs\Cloud\BackupCompanyToCloud;
use App\Jobs\Cloud\SyncProjectDocumentsToCloud;
use App\Models\Integration\IntegrationConnection;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Wathq\WathqLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Wathq, Google Drive / OneDrive, and the accounting-system connectors: all against fakes, no network. */
class Phase1IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private $facility;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->owner = $this->makeFacilityUser();
        $this->facility = $this->owner->facilities()->first();
        $this->facility->update(['owner_user_id' => $this->owner->id]);
        $this->actingAs($this->owner);
    }

    private function save(string $provider, array $input): IntegrationConnection
    {
        $p = app(IntegrationRegistry::class)->get($provider);

        return app(IntegrationManager::class)->save($p, $this->facility->id, $input, $this->owner->id);
    }

    private function linked(string $provider, array $input, array $oauth): IntegrationConnection
    {
        $c = $this->save($provider, $input);
        $c->credentials = array_merge((array) $c->credentials, ['oauth_access_token' => 'AT-live', 'oauth_refresh_token' => 'RT-1', 'oauth_expires_at' => time() + 3600], $oauth);
        $c->save();

        return $c->fresh();
    }

    // ---- OAuth -----------------------------------------------------------------------------------

    public function test_oauth_connect_and_callback_store_tokens_encrypted_and_never_log_them(): void
    {
        $this->save('quickbooks', ['client_id' => 'CID', 'client_secret' => 'CSECRET-123', 'environment' => 'sandbox']);
        $res = $this->post(route('facility.integrations.oauth.connect', 'quickbooks'));
        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://appcenter.intuit.com/connect/oauth2?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame(['CID', 'S256', 'com.intuit.quickbooks.accounting'], [$q['client_id'], $q['code_challenge_method'], $q['scope']]);
        $this->assertSame(route('facility.integrations.oauth.callback'), $q['redirect_uri']);

        Http::fake(['oauth.platform.intuit.com/*' => function (Request $r) {
            $this->assertSame('Basic ' . base64_encode('CID:CSECRET-123'), $r->header('Authorization')[0]);
            $this->assertSame('authorization_code', $r['grant_type']);
            $this->assertNotEmpty($r['code_verifier']);

            return Http::response(['access_token' => 'AT-SECRET-XYZ', 'refresh_token' => 'RT-SECRET-XYZ', 'expires_in' => 3600, 'token_type' => 'bearer']);
        }]);
        // wrong state → refused, nothing stored
        $this->get(route('facility.integrations.oauth.callback', ['state' => 'forged', 'code' => 'c', 'realmId' => '123']))->assertSessionHas('error');
        $this->post(route('facility.integrations.oauth.connect', 'quickbooks'));
        $state = session('integration_oauth.state');
        $this->get(route('facility.integrations.oauth.callback', ['state' => $state, 'code' => 'abc', 'realmId' => '9130350']))->assertSessionHas('success');

        $c = IntegrationConnection::where('facility_id', $this->facility->id)->where('provider', 'quickbooks')->first();
        $this->assertSame(['AT-SECRET-XYZ', '9130350'], [$c->credentials['oauth_access_token'], $c->credentials['oauth_realm_id']]);
        $raw = DB::table('integration_connections')->where('id', $c->id)->value('credentials');
        $this->assertStringNotContainsString('AT-SECRET-XYZ', $raw);
        $logs = DB::table('integration_logs')->where('provider', 'quickbooks')->get()->map(fn ($l) => json_encode($l))->implode(' ');
        foreach (['AT-SECRET-XYZ', 'RT-SECRET-XYZ', 'CSECRET-123'] as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
        $this->assertTrue(OAuthTokens::connected($c));
        $this->get(route('facility.integrations.connections.show', 'quickbooks'))->assertOk()->assertSee('9130350')->assertSee('استيراد إلى معالج الترحيل');
    }

    public function test_expired_access_token_is_refreshed_once_and_rotation_kept(): void
    {
        $c = $this->linked('xero', ['client_id' => 'X', 'client_secret' => 'Y'], ['oauth_tenant_id' => 'T-1', 'oauth_expires_at' => time() - 10]);
        Http::fake([
            'identity.xero.com/*' => Http::response(['access_token' => 'AT-2', 'refresh_token' => 'RT-2', 'expires_in' => 1800]),
            'api.xero.com/*' => Http::response(['Organisations' => [['Name' => 'شركة البناء']]]),
        ]);
        $p = app(IntegrationRegistry::class)->get('xero');
        $result = $p->testConnection(ConnectionContext::forConnection($c, $p));
        $this->assertTrue($result->ok, $result->message);
        $this->assertSame(['AT-2', 'RT-2'], [$c->fresh()->credentials['oauth_access_token'], $c->fresh()->credentials['oauth_refresh_token']]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.xero.com') && $r->header('xero-tenant-id')[0] === 'T-1' && $r->header('Authorization')[0] === 'Bearer AT-2');
    }

    // ---- accounting systems → migration wizard ---------------------------------------------------

    public function test_odoo_suppliers_flow_into_the_wizard_and_commit(): void
    {
        $this->save('odoo', ['url' => 'https://acme.odoo.com', 'database' => 'acme', 'username' => 'a@acme.sa', 'api_key' => 'ODOO-KEY']);
        Http::fake(['acme.odoo.com/jsonrpc' => function (Request $r) {
            $p = $r['params'];
            if ($p['method'] === 'authenticate') {
                return Http::response(['jsonrpc' => '2.0', 'result' => 7]);
            }
            $this->assertSame(['res.partner', 'search_read', [[['supplier_rank', '>', 0]]]], array_slice($p['args'], 3, 3));

            return Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'مؤسسة الحديد', 'vat' => '310123456700003', 'company_registry' => '1010123456', 'phone' => '0501111111', 'mobile' => false, 'email' => false, 'street' => 'طريق الملك فهد', 'city' => 'الرياض'],
                ['name' => 'Cement Co', 'vat' => false, 'company_registry' => false, 'phone' => false, 'mobile' => '0552222222', 'email' => 'x@c.sa', 'street' => false, 'city' => false],
            ]]);
        }]);
        $res = $this->post(route('facility.integrations.import', ['odoo', 'suppliers']));
        $res->assertRedirect();
        $this->assertMatchesRegularExpression('#/data-import/[A-Za-z0-9]{24}$#', $res->headers->get('Location'));
        $map = $this->get($res->headers->get('Location'))->assertOk()->assertSee('مؤسسة الحديد');
        $this->assertSame([], $map->viewData('problems'));
        $this->post($res->headers->get('Location') . '/commit')->assertSessionHas('success');
        $s = Supplier::where('facility_id', $this->facility->id)->where('name', 'مؤسسة الحديد')->first();
        $this->assertSame(['310123456700003', 'طريق الملك فهد، الرياض'], [$s->vat_number, $s->address]);
        $this->assertSame('0552222222', Supplier::where('name', 'Cement Co')->value('phone'));
        $this->assertSame(0, DB::table('integration_logs')->where('provider', 'odoo')->where('request_summary', 'like', '%ODOO-KEY%')->count());
    }

    public function test_quickbooks_xero_zoho_map_accounts_and_open_documents(): void
    {
        $reg = app(IntegrationRegistry::class);
        Http::fake([
            'sandbox-quickbooks.api.intuit.com/*' => Http::response(['QueryResponse' => ['Account' => [
                ['Id' => '1', 'AcctNum' => '1105', 'Name' => 'Bank', 'Classification' => 'Asset'],
                ['Id' => '2', 'Name' => 'Sales', 'Classification' => 'Revenue'],
            ]]]),
            'api.xero.com/api.xro/2.0/Invoices*' => Http::response(['Invoices' => [
                ['InvoiceNumber' => 'INV-9', 'Contact' => ['Name' => 'Al Bina'], 'DateString' => '2025-11-01T00:00:00', 'DueDateString' => '2025-12-01T00:00:00', 'Total' => 1150, 'TotalTax' => 150, 'AmountDue' => 400],
                ['InvoiceNumber' => 'INV-10', 'Contact' => ['Name' => 'Paid'], 'Date' => '/Date(1730419200000+0000)/', 'Total' => 10, 'TotalTax' => 0, 'AmountDue' => 0],
            ]]),
            'www.zohoapis.sa/books/v3/chartofaccounts*' => Http::response(['chartofaccounts' => [
                ['account_id' => '460000000000123', 'account_code' => '', 'account_name' => 'Petty Cash', 'account_type' => 'cash'],
                ['account_id' => '460000000000124', 'account_code' => '2100', 'account_name' => 'VAT Payable', 'account_type' => 'output_tax'],
            ], 'page_context' => ['has_more_page' => false]]),
        ]);
        $qb = $this->linked('quickbooks', ['client_id' => 'a', 'client_secret' => 'b', 'environment' => 'sandbox'], ['oauth_realm_id' => '55']);
        $rows = $reg->get('quickbooks')->fetch(ConnectionContext::forConnection($qb, $reg->get('quickbooks')), 'chart_of_accounts');
        $this->assertSame([['1105', 'asset'], ['QB2', 'revenue']], array_map(fn ($r) => [$r['code'], $r['type']], $rows));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v3/company/55/query') && str_contains(urldecode($r->url()), 'select * from Account'));

        $xero = $this->linked('xero', ['client_id' => 'a', 'client_secret' => 'b'], ['oauth_tenant_id' => 'T']);
        $rows = $reg->get('xero')->fetch(ConnectionContext::forConnection($xero, $reg->get('xero')), 'open_invoices');
        $this->assertSame([['number' => 'INV-9', 'party' => 'Al Bina', 'date' => '2025-11-01', 'due_date' => '2025-12-01', 'total' => 1150, 'tax_amount' => 150, 'paid' => 750.0, 'notes' => 'Xero']], $rows);

        $zoho = $this->linked('zoho_books', ['data_center' => 'sa', 'client_id' => 'a', 'client_secret' => 'b'], ['oauth_organization_id' => '777']);
        $rows = $reg->get('zoho_books')->fetch(ConnectionContext::forConnection($zoho, $reg->get('zoho_books')), 'chart_of_accounts');
        $this->assertSame([['Z00000123', 'asset'], ['2100', 'liability']], array_map(fn ($r) => [$r['code'], $r['type']], $rows));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'zohoapis.sa') && str_contains($r->url(), 'organization_id=777') && $r->header('Authorization')[0] === 'Zoho-oauthtoken AT-live');
        // Zoho sign-in goes to the Saudi accounts server
        $this->assertStringStartsWith('https://accounts.zoho.sa/oauth/v2/auth', $reg->get('zoho_books')->oauthConfig(ConnectionContext::forConnection($zoho, $reg->get('zoho_books')))['authorize']);
    }

    public function test_wafeq_and_qoyod_read_paged_contacts(): void
    {
        $reg = app(IntegrationRegistry::class);
        Http::fake([
            'api.wafeq.com/v1/contacts/?page=2*' => Http::response(['count' => 2, 'next' => null, 'results' => [['name' => 'عميل 2', 'tax_registration_number' => '300000000000003']]]),
            'api.wafeq.com/v1/contacts/*' => Http::response(['count' => 2, 'next' => 'https://api.wafeq.com/v1/contacts/?page=2&is_customer=true', 'results' => [['name' => 'عميل 1', 'email' => 'a@b.sa']]]),
            'api.qoyod.com/2.0/vendors*' => Http::response(['contacts' => [['name' => 'مورد قيود', 'tax_number' => '311111111100003', 'phone_number' => '0500000000']]]),
        ]);
        $w = $this->save('wafeq', ['api_key' => 'WK']);
        $rows = $reg->get('wafeq')->fetch(ConnectionContext::forConnection($w, $reg->get('wafeq')), 'customers');
        $this->assertSame(['عميل 1', 'عميل 2'], array_column($rows, 'name'));
        $this->assertSame('300000000000003', $rows[1]['vat_number']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.wafeq.com') && $r->header('Authorization')[0] === 'Api-Key WK');

        $q = $this->save('qoyod', ['api_key' => 'QK']);
        $rows = $reg->get('qoyod')->fetch(ConnectionContext::forConnection($q, $reg->get('qoyod')), 'suppliers');
        $this->assertSame([['مورد قيود', '311111111100003', '0500000000']], array_map(fn ($r) => [$r['name'], $r['vat_number'], $r['phone']], $rows));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.qoyod.com') && $r->header('API-KEY')[0] === 'QK');

        // Daftra is listed but not usable yet
        $this->assertSame('coming_soon', $reg->get('daftra')->availability());
        $this->post(route('facility.integrations.import', ['daftra', 'customers']))->assertNotFound();
    }

    // ---- cloud drives -------------------------------------------------------------------------------

    private function projectWithDocument(): array
    {
        $cityId = DB::table('cities')->insertGetId(['name' => 'R', 'slug' => 'r-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('products')->insertGetId(['facility_id' => $this->facility->id, 'city_id' => $cityId, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_translations')->insert(['product_id' => $pid, 'locale' => app()->getLocale(), 'title' => 'برج العليا']);
        Storage::disk('local')->put('workspace/test/plan.pdf', '%PDF-1.4 test');
        $doc = DB::table('workspace_documents')->insertGetId(['product_id' => $pid, 'owner_facility_id' => $this->facility->id, 'code' => 'A-101', 'title' => 'Ground floor', 'current_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rev = DB::table('workspace_document_revisions')->insertGetId(['workspace_document_id' => $doc, 'revision' => 1, 'path' => 'workspace/test/plan.pdf', 'original_name' => 'plan.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 13, 'uploaded_by_facility_id' => $this->facility->id, 'created_at' => now(), 'updated_at' => now()]);

        return [$pid, $rev];
    }

    public function test_google_drive_sync_uploads_each_revision_once_into_a_project_folder(): void
    {
        Storage::fake('local');
        [, $rev] = $this->projectWithDocument();
        $c = $this->linked('google_drive', ['client_id' => 'g', 'client_secret' => 's', 'root_folder' => 'Madar'], []);
        $created = [];
        Http::fake([
            'www.googleapis.com/drive/v3/files*' => function (Request $r) use (&$created) {
                if ($r->method() === 'GET') {
                    return Http::response(['files' => []]);   // no existing folders
                }
                $created[] = $r['name'];

                return Http::response(['id' => 'F' . count($created)]);
            },
            'www.googleapis.com/upload/drive/v3/files?upload_id=xyz' => Http::response(['id' => 'FILE-1']),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=xyz']),
        ]);
        (new SyncProjectDocumentsToCloud($c->id))->handle();
        $this->assertSame(['Madar', 'برج العليا #' . DB::table('workspace_documents')->value('product_id'), 'A-101 - Ground floor'], $created);
        $this->assertSame('FILE-1', DB::table('cloud_sync_items')->where('source_id', $rev)->value('remote_id'));

        Http::fake();   // a second run uploads nothing new
        (new SyncProjectDocumentsToCloud($c->id))->handle();
        Http::assertNothingSent();
        $this->assertSame(1, DB::table('cloud_sync_items')->count());
    }

    public function test_onedrive_upload_session_and_queued_buttons(): void
    {
        Storage::fake('local');
        $this->projectWithDocument();
        $c = $this->linked('onedrive', ['tenant' => '0f0e8a3c-1111-2222-3333-444455556666', 'client_id' => 'm', 'client_secret' => 's'], []);
        Http::fake([
            'graph.microsoft.com/*' => Http::response(['uploadUrl' => 'https://acme-my.sharepoint.com/upload/session-1']),
            'acme-my.sharepoint.com/*' => function (Request $r) {
                $this->assertSame('bytes 0-12/13', $r->header('Content-Range')[0]);

                return Http::response(['id' => 'ITEM-1'], 201);
            },
        ]);
        (new SyncProjectDocumentsToCloud($c->id))->handle();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/me/drive/root:/Madar/') && str_ends_with($r->url(), ':/createUploadSession'));
        $this->assertSame('ITEM-1', DB::table('cloud_sync_items')->value('remote_id'));

        Bus::fake();
        $this->post(route('facility.integrations.cloud-sync', 'onedrive'), ['what' => 'backup'])->assertSessionHas('success');
        $this->post(route('facility.integrations.cloud-sync', 'onedrive'), ['what' => 'documents'])->assertSessionHas('success');
        Bus::assertDispatched(BackupCompanyToCloud::class, fn ($j) => $j->connectionId === $c->id);
        Bus::assertDispatched(SyncProjectDocumentsToCloud::class);
    }

    public function test_backup_uploads_a_company_zip_and_keeps_no_local_copy(): void
    {
        $c = $this->linked('onedrive', ['tenant' => 'organizations', 'client_id' => 'm', 'client_secret' => 's'], []);
        $uploaded = null;
        Http::fake([
            'graph.microsoft.com/*' => function (Request $r) use (&$uploaded) {
                $uploaded = urldecode($r->url());

                return Http::response(['uploadUrl' => 'https://acme-my.sharepoint.com/upload/s2']);
            },
            'acme-my.sharepoint.com/*' => Http::response(['id' => 'ZIP-1'], 201),
        ]);
        (new BackupCompanyToCloud($c->id))->handle();
        $this->assertMatchesRegularExpression('#/Madar/Backups/company-' . $this->facility->id . '-\d{8}-\d{6}\.zip:/createUploadSession$#', $uploaded);
        $this->assertTrue($c->fresh()->last_sync_result['ok']);
        $this->assertSame([], glob(storage_path('app/private/cloud-backups/' . $this->facility->id . '-*')) ?: []);
    }

    // ---- Wathq -----------------------------------------------------------------------------------------

    public function test_wathq_lookup_normalizes_caches_and_marks_verified(): void
    {
        $this->post(route('facility.wathq.lookup'), ['cr' => '1010123456'])->assertStatus(422)->assertJsonPath('ok', false);   // not configured

        $this->save('wathq', ['api_key' => 'WATHQ-KEY']);
        Http::fake([
            'api.wathq.sa/v5/commercialregistration/fullinfo/1010123456' => Http::response([
                'crName' => 'شركة البناء المتحدة', 'crNumber' => '1010123456', 'crEntityNumber' => '7001234567', 'expiryDate' => '2027-03-01',
                'status' => ['id' => 1, 'name' => 'نشط'], 'businessType' => ['name' => 'شركة ذات مسؤولية محدودة'], 'location' => ['name' => 'الرياض'],
                'activities' => ['isic' => [['id' => '410010', 'name' => 'إنشاءات عامة للمباني']]],
            ]),
            'api.wathq.sa/v5/commercialregistration/address/1010123456' => Http::response([[
                'buildingNumber' => '2345', 'streetName' => 'طريق العليا', 'district' => 'العليا', 'city' => 'الرياض', 'zipCode' => '12211', 'additionalNumber' => '6789',
            ]]),
            'api.wathq.sa/*' => Http::response(['code' => 'NOT_FOUND'], 404),
        ]);
        $res = $this->post(route('facility.wathq.lookup'), ['cr' => '١٠١٠١٢٣٤٥٦'])->assertOk();   // Arabic-Indic digits accepted
        $res->assertJsonPath('data.name', 'شركة البناء المتحدة')->assertJsonPath('data.status', 'نشط')->assertJsonPath('data.expiry_date', '2027-03-01')
            ->assertJsonPath('data.address.line', '2345 طريق العليا، العليا، الرياض، 12211-6789')->assertJsonPath('data.activities.0', 'إنشاءات عامة للمباني');
        Http::assertSent(fn (Request $r) => $r->header('apiKey')[0] === 'WATHQ-KEY');
        $this->assertArrayHasKey('1010123456', WathqLookup::verified($this->facility->id));

        $this->post(route('facility.wathq.lookup'), ['cr' => '1010123456'])->assertOk();
        Http::assertSentCount(2);   // second lookup served from cache (each inquiry is billed)
        $this->post(route('facility.wathq.lookup'), ['cr' => '4030999999'])->assertStatus(422)->assertJsonPath('message', 'لا يوجد سجل تجاري بهذا الرقم.');
        $this->post(route('facility.wathq.lookup'), ['cr' => '12'])->assertStatus(422);

        // the badge and the button on the supplier form
        Supplier::create(['facility_id' => $this->facility->id, 'name' => 'x', 'cr_number' => '1010123456', 'is_active' => true]);
        $this->get(route('facility.suppliers.index', ['edit' => Supplier::first()->id]))->assertOk()->assertSee('تحقق من واثق')->assertSee('موثق من واثق');
    }

    public function test_wathq_key_rejected_is_reported_and_other_companies_see_nothing(): void
    {
        $this->save('wathq', ['api_key' => 'BAD']);
        Http::fake(['api.wathq.sa/*' => Http::response(['message' => 'Invalid ApiKey'], 401)]);
        $this->post(route('facility.wathq.lookup'), ['cr' => '1010123456'])->assertStatus(422)->assertJsonPath('ok', false);
        $p = app(IntegrationRegistry::class)->get('wathq');
        $c = IntegrationConnection::where('provider', 'wathq')->first();
        $this->assertFalse($p->testConnection(ConnectionContext::forConnection($c, $p))->ok);

        $other = $this->makeFacilityUser();
        $other->facilities()->first()->update(['owner_user_id' => $other->id]);
        $this->actingAs($other)->post(route('facility.wathq.lookup'), ['cr' => '1010123456'])->assertStatus(422)->assertJsonPath('message', 'خدمة واثق غير مفعلة. أضف مفتاح واثق من صفحة التكاملات.');
    }
}

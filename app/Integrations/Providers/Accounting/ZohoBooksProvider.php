<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Contracts\UsesOAuth;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\OAuthTokens;
use App\Integrations\Support\TestResult;

/** Zoho Books API v3 (OAuth 2.0). The data centre decides the domains: Saudi accounts use zoho.sa / zohoapis.sa. */
class ZohoBooksProvider extends AccountingProvider implements UsesOAuth
{
    public const DATA_CENTERS = ['sa' => 'Saudi Arabia (.sa)', 'com' => 'United States (.com)', 'eu' => 'Europe (.eu)', 'in' => 'India (.in)', 'com.au' => 'Australia (.com.au)', 'ae' => 'UAE (.ae)'];

    public function key(): string { return 'zoho_books'; }

    public function name(): array { return ['ar' => 'زوهو بوكس', 'en' => 'Zoho Books']; }

    public function description(): array
    {
        return ['ar' => 'استيراد الحسابات وجهات الاتصال والفواتير المفتوحة من زوهو بوكس.', 'en' => 'Import accounts, contacts and open invoices / bills from Zoho Books.'];
    }

    public function docsUrl(): ?string { return 'https://www.zoho.com/books/api/v3/oauth/'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('data_center', 'مركز البيانات', 'Data centre')->options(self::DATA_CENTERS)->default('sa')->required(),
            Field::text('client_id', 'Client ID', 'Client ID')->required()->help('api-console.zoho.sa → Server-based Applications'),
            Field::secret('client_secret', 'Client Secret', 'Client Secret')->required(),
        ];
    }

    private function dc(ConnectionContext $ctx): string
    {
        $dc = (string) $ctx->get('data_center', 'sa');

        return array_key_exists($dc, self::DATA_CENTERS) ? $dc : 'sa';
    }

    public function oauthConfig(ConnectionContext $ctx): array
    {
        return [
            'authorize' => 'https://accounts.zoho.' . $this->dc($ctx) . '/oauth/v2/auth',
            'token' => 'https://accounts.zoho.' . $this->dc($ctx) . '/oauth/v2/token',
            'scopes' => ['ZohoBooks.settings.READ', 'ZohoBooks.accountants.READ', 'ZohoBooks.contacts.READ', 'ZohoBooks.invoices.READ', 'ZohoBooks.bills.READ'],
            'scope_separator' => ',',
            'params' => ['access_type' => 'offline', 'prompt' => 'consent'],
        ];
    }

    private function api(ConnectionContext $ctx): string
    {
        return 'https://www.zohoapis.' . $this->dc($ctx) . '/books/v3';
    }

    public function afterConnect(ConnectionContext $ctx, array $tokens, array $callback): array
    {
        $r = $ctx->http()->send('GET', $this->api($ctx) . '/organizations', [], 'organizations', fn ($req) => $req->withHeaders(['Authorization' => 'Zoho-oauthtoken ' . $tokens['access_token']]));
        $orgs = (array) $r?->json('organizations', []);
        $org = collect($orgs)->firstWhere('is_default_org', true) ?? ($orgs[0] ?? null);
        if (!$org) {
            throw new \RuntimeException('No Zoho Books organization found for this account');
        }

        return ['organization_id' => (string) $org['organization_id'], 'organization_name' => mb_substr((string) ($org['name'] ?? ''), 0, 150)];
    }

    private function list(ConnectionContext $ctx, string $path, array $query, string $key): array
    {
        $token = OAuthTokens::accessToken($ctx) ?? throw new \RuntimeException('Connect Zoho Books first (sign-in expired or missing)');
        $out = [];
        for ($page = 1; count($out) < self::MAX_ROWS; $page++) {
            $r = $ctx->http()->send('GET', $this->api($ctx) . '/' . $path, ['query' => $query + ['organization_id' => $ctx->get('oauth_organization_id'), 'page' => $page, 'per_page' => 200]],
                'list ' . $path, fn ($req) => $req->withHeaders(['Authorization' => 'Zoho-oauthtoken ' . $token]));
            if (!$r || !$r->successful()) {
                throw $this->failed($r, 'Zoho Books ' . $path);
            }
            $out = array_merge($out, (array) $r->json($key, []));
            if (!$r->json('page_context.has_more_page')) {
                break;
            }
        }

        return $out;
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        if (blank($ctx->get('oauth_organization_id'))) {
            return TestResult::fail('Not connected yet: press "Connect account"');
        }
        try {
            $this->list($ctx, 'chartofaccounts', ['per_page' => 1], 'chartofaccounts');

            return TestResult::ok('Connected to ' . ($ctx->get('oauth_organization_name') ?: 'Zoho Books'));
        } catch (\Throwable $e) {
            return TestResult::fail($e->getMessage());
        }
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $contact = fn ($c) => [
            'name' => $c['contact_name'], 'vat_number' => ($c['tax_reg_no'] ?? $c['vat_reg_no'] ?? null) ?: null, 'cr_number' => null,
            'phone' => ($c['mobile'] ?? $c['phone'] ?? null) ?: null, 'email' => ($c['email'] ?? null) ?: null,
            'contact_person' => trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: null, 'address' => null,
        ];
        $doc = fn ($d, $num, $party) => [
            'number' => $d[$num], 'party' => $d[$party] ?? null, 'date' => self::date($d['date'] ?? null), 'due_date' => self::date($d['due_date'] ?? null),
            'total' => $d['total'], 'tax_amount' => null, 'paid' => round((float) $d['total'] - (float) $d['balance'], 2), 'notes' => 'Zoho Books',
        ];

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) (($a['account_code'] ?? '') !== '' ? $a['account_code'] : 'Z' . substr((string) $a['account_id'], -8)),
                'name_ar' => $a['account_name'], 'name_en' => $a['account_name'], 'type' => self::accountType($a['account_type'] ?? null),
            ], $this->list($ctx, 'chartofaccounts', [], 'chartofaccounts')),
            'customers' => array_map($contact, $this->list($ctx, 'contacts', ['contact_type' => 'customer'], 'contacts')),
            'suppliers' => array_map($contact, $this->list($ctx, 'contacts', ['contact_type' => 'vendor'], 'contacts')),
            'open_invoices' => array_map(fn ($d) => $doc($d, 'invoice_number', 'customer_name'), $this->list($ctx, 'invoices', ['status' => 'unpaid'], 'invoices')),
            'open_bills' => array_map(fn ($d) => $doc($d, 'bill_number', 'vendor_name'), $this->list($ctx, 'bills', ['status' => 'open'], 'bills')),
        });
    }
}

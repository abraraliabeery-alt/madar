<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Contracts\UsesOAuth;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\OAuthTokens;
use App\Integrations\Support\TestResult;

/** QuickBooks Online Accounting API (OAuth 2.0, the company signs in at Intuit). */
class QuickBooksProvider extends AccountingProvider implements UsesOAuth
{
    public function key(): string { return 'quickbooks'; }

    public function name(): array { return ['ar' => 'كويك بوكس أونلاين', 'en' => 'QuickBooks Online']; }

    public function description(): array
    {
        return ['ar' => 'استيراد الحسابات والعملاء والموردين والفواتير والفواتير الواردة المفتوحة.', 'en' => 'Import accounts, customers, vendors, open invoices and bills.'];
    }

    public function docsUrl(): ?string { return 'https://developer.intuit.com/app/developer/qbo/docs/develop/authentication-and-authorization/oauth-2.0'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('client_id', 'Client ID', 'Client ID')->required()->help('developer.intuit.com → My apps → Keys & credentials'),
            Field::secret('client_secret', 'Client Secret', 'Client Secret')->required(),
            Field::text('environment', 'البيئة', 'Environment')->options(['production' => 'Production', 'sandbox' => 'Sandbox'])->default('production'),
        ];
    }

    public function oauthConfig(ConnectionContext $ctx): array
    {
        return [
            'authorize' => 'https://appcenter.intuit.com/connect/oauth2',
            'token' => 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer',
            'scopes' => ['com.intuit.quickbooks.accounting'],
            'client_auth' => 'basic',
        ];
    }

    public function afterConnect(ConnectionContext $ctx, array $tokens, array $callback): array
    {
        $realm = (string) ($callback['realmId'] ?? '');
        if (!preg_match('/^\d{1,30}$/', $realm)) {
            throw new \RuntimeException('QuickBooks did not return the company (realmId)');
        }

        return ['realm_id' => $realm];
    }

    private function base(ConnectionContext $ctx): string
    {
        $host = $ctx->get('environment') === 'sandbox' ? 'https://sandbox-quickbooks.api.intuit.com' : 'https://quickbooks.api.intuit.com';

        return $host . '/v3/company/' . $ctx->get('oauth_realm_id');
    }

    /** QuickBooks query language, paged by STARTPOSITION. */
    private function query(ConnectionContext $ctx, string $entity, string $where = ''): array
    {
        $token = OAuthTokens::accessToken($ctx) ?? throw new \RuntimeException('Connect QuickBooks first (sign-in expired or missing)');
        $out = [];
        for ($start = 1; count($out) < self::MAX_ROWS; $start += 1000) {
            $r = $ctx->http()->send('GET', $this->base($ctx) . '/query', ['query' => ['query' => "select * from {$entity}{$where} STARTPOSITION {$start} MAXRESULTS 1000", 'minorversion' => 70]], 'query ' . $entity, fn ($req) => $req->withToken($token));
            if (!$r || !$r->successful()) {
                throw $this->failed($r, 'QuickBooks ' . $entity);
            }
            $page = (array) $r->json('QueryResponse.' . $entity, []);
            $out = array_merge($out, $page);
            if (count($page) < 1000) {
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
        if (blank($ctx->get('oauth_realm_id'))) {
            return TestResult::fail('Not connected yet: press "Connect account"');
        }
        $token = OAuthTokens::accessToken($ctx);
        if (!$token) {
            return TestResult::fail('Sign-in expired: press "Connect account" again');
        }
        $r = $ctx->http()->send('GET', $this->base($ctx) . '/companyinfo/' . $ctx->get('oauth_realm_id'), [], 'test_connection', fn ($req) => $req->withToken($token));

        return $r && $r->successful() ? TestResult::ok('Connected to ' . ($r->json('CompanyInfo.CompanyName') ?? 'QuickBooks')) : $this->fromResponse($r);
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $party = fn ($p) => [
            'name' => $p['DisplayName'] ?? $p['CompanyName'] ?? null, 'vat_number' => $p['PrimaryTaxIdentifier'] ?? null, 'cr_number' => null,
            'phone' => $p['PrimaryPhone']['FreeFormNumber'] ?? null, 'email' => $p['PrimaryEmailAddr']['Address'] ?? null,
            'contact_person' => trim(($p['GivenName'] ?? '') . ' ' . ($p['FamilyName'] ?? '')) ?: null,
            'address' => trim(implode('، ', array_filter([$p['BillAddr']['Line1'] ?? null, $p['BillAddr']['City'] ?? null]))) ?: null,
        ];
        $doc = fn ($d, $partyRef) => [
            'number' => $d['DocNumber'] ?? ('QB-' . $d['Id']), 'party' => $d[$partyRef]['name'] ?? null, 'date' => self::date($d['TxnDate'] ?? null),
            'due_date' => self::date($d['DueDate'] ?? null), 'total' => $d['TotalAmt'], 'tax_amount' => $d['TxnTaxDetail']['TotalTax'] ?? 0,
            'paid' => round((float) $d['TotalAmt'] - (float) $d['Balance'], 2), 'notes' => 'QuickBooks',
        ];

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) (($a['AcctNum'] ?? '') !== '' ? $a['AcctNum'] : 'QB' . $a['Id']), 'name_ar' => $a['Name'], 'name_en' => $a['Name'],
                'type' => self::accountType($a['Classification'] ?? $a['AccountType'] ?? null),
            ], $this->query($ctx, 'Account')),
            'customers' => array_map($party, $this->query($ctx, 'Customer')),
            'suppliers' => array_map($party, $this->query($ctx, 'Vendor')),
            'open_invoices' => array_map(fn ($d) => $doc($d, 'CustomerRef'), $this->query($ctx, 'Invoice', " where Balance > '0'")),
            'open_bills' => array_map(fn ($d) => $doc($d, 'VendorRef'), $this->query($ctx, 'Bill', " where Balance > '0'")),
        });
    }
}

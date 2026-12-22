<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Contracts\UsesOAuth;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\OAuthTokens;
use App\Integrations\Support\TestResult;

/** Xero Accounting API (OAuth 2.0; the organisation is picked at sign-in, its tenant id is kept). */
class XeroProvider extends AccountingProvider implements UsesOAuth
{
    private const API = 'https://api.xero.com/api.xro/2.0';

    public function key(): string { return 'xero'; }

    public function name(): array { return ['ar' => 'زيرو (Xero)', 'en' => 'Xero']; }

    public function description(): array
    {
        return ['ar' => 'استيراد الحسابات وجهات الاتصال والفواتير المفتوحة من زيرو.', 'en' => 'Import accounts, contacts and open invoices / bills from Xero.'];
    }

    public function docsUrl(): ?string { return 'https://developer.xero.com/documentation/guides/oauth2/auth-flow'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('client_id', 'Client ID', 'Client ID')->required()->help('developer.xero.com → My Apps → Configuration'),
            Field::secret('client_secret', 'Client Secret', 'Client Secret')->required(),
            Field::text('scopes', 'الصلاحيات', 'Scopes')->default('offline_access accounting.settings.read accounting.contacts.read accounting.transactions.read')
                ->help('Apps created after 2 March 2026 use the granular scopes (e.g. accounting.invoices.read) instead of accounting.transactions.read'),
        ];
    }

    public function oauthConfig(ConnectionContext $ctx): array
    {
        return [
            'authorize' => 'https://login.xero.com/identity/connect/authorize',
            'token' => 'https://identity.xero.com/connect/token',
            'scopes' => preg_split('/\s+/', trim((string) $ctx->get('scopes', 'offline_access accounting.settings.read accounting.contacts.read accounting.transactions.read'))),
            'client_auth' => 'basic',
        ];
    }

    public function afterConnect(ConnectionContext $ctx, array $tokens, array $callback): array
    {
        $r = $ctx->http()->send('GET', 'https://api.xero.com/connections', [], 'connections', fn ($req) => $req->withToken($tokens['access_token']));
        $tenant = collect((array) $r?->json())->firstWhere('tenantType', 'ORGANISATION');
        if (!$tenant) {
            throw new \RuntimeException('No Xero organisation was authorised');
        }

        return ['tenant_id' => $tenant['tenantId'], 'tenant_name' => mb_substr((string) ($tenant['tenantName'] ?? ''), 0, 150)];
    }

    private function get(ConnectionContext $ctx, string $path, array $query, string $key): array
    {
        $token = OAuthTokens::accessToken($ctx) ?? throw new \RuntimeException('Connect Xero first (sign-in expired or missing)');
        $out = [];
        for ($page = 1; count($out) < self::MAX_ROWS; $page++) {
            $q = $path === 'Accounts' ? $query : $query + ['page' => $page];
            $r = $ctx->http()->send('GET', self::API . '/' . $path, ['query' => $q], 'get ' . $path,
                fn ($req) => $req->withToken($token)->withHeaders(['xero-tenant-id' => (string) $ctx->get('oauth_tenant_id')]));
            if (!$r || !$r->successful()) {
                throw $this->failed($r, 'Xero ' . $path);
            }
            $items = (array) $r->json($key, []);
            $out = array_merge($out, $items);
            if ($path === 'Accounts' || count($items) < 100) {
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
        if (blank($ctx->get('oauth_tenant_id'))) {
            return TestResult::fail('Not connected yet: press "Connect account"');
        }
        try {
            $org = $this->get($ctx, 'Organisation', [], 'Organisations');

            return TestResult::ok('Connected to ' . ($org[0]['Name'] ?? 'Xero'));
        } catch (\Throwable $e) {
            return TestResult::fail($e->getMessage());
        }
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $contact = fn ($c) => [
            'name' => $c['Name'], 'vat_number' => $c['TaxNumber'] ?? null, 'cr_number' => $c['CompanyNumber'] ?? null,
            'phone' => collect($c['Phones'] ?? [])->map(fn ($p) => trim(($p['PhoneAreaCode'] ?? '') . ($p['PhoneNumber'] ?? '')))->filter()->first(),
            'email' => $c['EmailAddress'] ?? null, 'contact_person' => trim(($c['FirstName'] ?? '') . ' ' . ($c['LastName'] ?? '')) ?: null,
            'address' => collect($c['Addresses'] ?? [])->map(fn ($a) => trim(implode('، ', array_filter([$a['AddressLine1'] ?? null, $a['City'] ?? null]))))->filter()->first(),
        ];
        $invoices = fn ($type) => array_map(fn ($i) => [
            'number' => $i['InvoiceNumber'] ?: ($i['Reference'] ?? $i['InvoiceID']), 'party' => $i['Contact']['Name'] ?? null,
            'date' => self::date($i['DateString'] ?? $i['Date'] ?? null), 'due_date' => self::date($i['DueDateString'] ?? $i['DueDate'] ?? null),
            'total' => $i['Total'], 'tax_amount' => $i['TotalTax'] ?? 0, 'paid' => round((float) $i['Total'] - (float) $i['AmountDue'], 2), 'notes' => 'Xero',
        ], array_values(array_filter($this->get($ctx, 'Invoices', ['Statuses' => 'AUTHORISED', 'where' => 'Type=="' . $type . '"'], 'Invoices'), fn ($i) => (float) ($i['AmountDue'] ?? 0) > 0)));

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) (($a['Code'] ?? '') !== '' ? $a['Code'] : substr((string) $a['AccountID'], 0, 8)), 'name_ar' => $a['Name'], 'name_en' => $a['Name'],
                'type' => self::accountType($a['Class'] ?? $a['Type'] ?? null),
            ], $this->get($ctx, 'Accounts', [], 'Accounts')),
            'customers' => array_map($contact, $this->get($ctx, 'Contacts', ['where' => 'IsCustomer==true'], 'Contacts')),
            'suppliers' => array_map($contact, $this->get($ctx, 'Contacts', ['where' => 'IsSupplier==true'], 'Contacts')),
            'open_invoices' => $invoices('ACCREC'),
            'open_bills' => $invoices('ACCPAY'),
        });
    }
}

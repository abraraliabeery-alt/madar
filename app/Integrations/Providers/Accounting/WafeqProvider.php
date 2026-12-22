<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * Wafeq accounting API: https://api.wafeq.com/v1, "Authorization: Api-Key …", optional X-Wafeq-Organization,
 * lists paged as {count, next, results}. Field names are read defensively (several spellings) because the
 * reference renders its schemas client-side; check one real import's validation report before committing.
 */
class WafeqProvider extends AccountingProvider
{
    private const API = 'https://api.wafeq.com/v1';

    public function key(): string { return 'wafeq'; }

    public function name(): array { return ['ar' => 'وافق', 'en' => 'Wafeq']; }

    public function description(): array
    {
        return ['ar' => 'استيراد دليل الحسابات وجهات الاتصال والفواتير المفتوحة من وافق.', 'en' => 'Import accounts, contacts and open invoices / bills from Wafeq.'];
    }

    public function docsUrl(): ?string { return 'https://docs.wafeq.com/accounting/reference'; }

    public function credentialSchema(): array
    {
        return [
            Field::secret('api_key', 'مفتاح API', 'API key')->required()->help('Wafeq: Settings → Developer → API keys (requires a plan with API access)'),
            Field::text('organization_id', 'معرف المنشأة (عند تعدد المنشآت)', 'Organization ID (multi-organization keys)'),
        ];
    }

    private function list(ConnectionContext $ctx, string $path, array $query = []): array
    {
        $out = [];
        $url = self::API . '/' . $path . '/';
        $q = $query + ['page_size' => 100];
        for ($i = 0; $url && $i < 300 && count($out) < self::MAX_ROWS; $i++) {
            $r = $ctx->http()->send('GET', $url, ['query' => $q], 'list ' . $path, fn ($req) => $req->withHeaders(array_filter([
                'Authorization' => 'Api-Key ' . $ctx->get('api_key'), 'X-Wafeq-Organization' => $ctx->get('organization_id'),
            ])));
            if (!$r || !$r->successful()) {
                throw $this->failed($r, 'Wafeq ' . $path);
            }
            $out = array_merge($out, (array) $r->json('results', []));
            $next = $r->json('next');
            // follow "next" only on Wafeq's own host
            $url = is_string($next) && str_starts_with($next, self::API . '/') && $next !== $url ? $next : null;
            $q = [];
        }

        return $out;
    }

    private static function pick(array $a, array $keys): mixed
    {
        foreach ($keys as $k) {
            $v = data_get($a, $k);
            if ($v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        $r = $ctx->http()->send('GET', self::API . '/accounts/', ['query' => ['page_size' => 1]], 'test_connection', fn ($req) => $req->withHeaders(array_filter([
            'Authorization' => 'Api-Key ' . $ctx->get('api_key'), 'X-Wafeq-Organization' => $ctx->get('organization_id'),
        ])));

        return $this->fromResponse($r, 'Connected to Wafeq');
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $contact = fn ($c) => [
            'name' => self::pick($c, ['name', 'name_en', 'name_ar']),
            'vat_number' => self::pick($c, ['tax_registration_number', 'vat_number', 'tax_number']),
            'cr_number' => self::pick($c, ['commercial_registration_number', 'cr_number']),
            'phone' => self::pick($c, ['phone', 'mobile']), 'email' => self::pick($c, ['email']),
            'address' => self::pick($c, ['address.street_address', 'address.city', 'city']),
        ];
        $doc = fn ($d, array $num, array $date, array $due) => [
            'number' => self::pick($d, $num), 'party' => self::pick($d, ['contact.name', 'contact_name', 'contact']),
            'date' => self::date(self::pick($d, $date)), 'due_date' => self::date(self::pick($d, $due)),
            'total' => self::pick($d, ['total_amount', 'amount', 'total']), 'tax_amount' => self::pick($d, ['tax_amount', 'total_tax_amount']),
            'paid' => ($t = self::pick($d, ['total_amount', 'amount', 'total'])) !== null && ($due_ = self::pick($d, ['amount_due', 'balance', 'outstanding_amount'])) !== null ? round((float) $t - (float) $due_, 2) : null,
            'notes' => 'Wafeq',
        ];
        $open = fn ($d) => (float) (self::pick($d, ['amount_due', 'balance', 'outstanding_amount']) ?? 1) > 0
            && !in_array(strtoupper((string) ($d['status'] ?? '')), ['PAID', 'DRAFT', 'VOID', 'CANCELLED'], true);

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) self::pick($a, ['code', 'account_code']), 'name_ar' => self::pick($a, ['name_ar', 'name']), 'name_en' => self::pick($a, ['name_en', 'name']),
                'type' => self::accountType(self::pick($a, ['classification', 'type'])),
            ], $this->list($ctx, 'accounts')),
            'customers' => array_map($contact, $this->list($ctx, 'contacts', ['is_customer' => 'true'])),
            'suppliers' => array_map($contact, $this->list($ctx, 'contacts', ['is_supplier' => 'true'])),
            'open_invoices' => array_map(fn ($d) => $doc($d, ['invoice_number', 'reference', 'id'], ['invoice_date', 'date'], ['invoice_due_date', 'due_date']),
                array_values(array_filter($this->list($ctx, 'invoices', ['expand' => 'contact']), $open))),
            'open_bills' => array_map(fn ($d) => $doc($d, ['bill_number', 'reference', 'id'], ['bill_date', 'date'], ['bill_due_date', 'due_date']),
                array_values(array_filter($this->list($ctx, 'bills', ['expand' => 'contact']), $open))),
        });
    }
}

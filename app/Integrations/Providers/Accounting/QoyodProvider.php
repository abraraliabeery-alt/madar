<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * Qoyod REST API v2 (https://api.qoyod.com/2.0, "API-KEY" header, key from the business's general settings;
 * included with paid plans). The public reference (apidoc.qoyod.com) is a JavaScript page, so response field
 * names are read defensively; check the first import's validation report before committing.
 */
class QoyodProvider extends AccountingProvider
{
    private const API = 'https://api.qoyod.com/2.0';

    public function key(): string { return 'qoyod'; }

    public function name(): array { return ['ar' => 'قيود', 'en' => 'Qoyod']; }

    public function description(): array
    {
        return ['ar' => 'استيراد الحسابات والعملاء والموردين والفواتير المفتوحة من قيود.', 'en' => 'Import accounts, customers, vendors and open invoices / bills from Qoyod.'];
    }

    public function docsUrl(): ?string { return 'https://apidoc.qoyod.com/'; }

    public function credentialSchema(): array
    {
        return [Field::secret('api_key', 'مفتاح API', 'API key')->required()->help('قيود: الإعدادات العامة → مفتاح API')];
    }

    private function get(ConnectionContext $ctx, string $path, array $keys): array
    {
        $out = [];
        for ($page = 1; $page <= 200 && count($out) < self::MAX_ROWS; $page++) {
            $r = $ctx->http()->send('GET', self::API . '/' . $path, ['query' => ['page' => $page]], 'list ' . $path, fn ($req) => $req->withHeaders(['API-KEY' => (string) $ctx->get('api_key')]));
            if (!$r || !$r->successful()) {
                if ($r && $r->status() === 404 && $out) {
                    break;
                }
                throw $this->failed($r, 'Qoyod ' . $path);
            }
            $items = [];
            foreach ($keys as $k) {
                if (is_array($r->json($k))) {
                    $items = (array) $r->json($k);
                    break;
                }
            }
            $out = array_merge($out, $items);
            if (count($items) === 0 || !$r->json('meta.next_page') && !$r->json('links.next') && count($items) < 100) {
                break;
            }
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
        $r = $ctx->http()->send('GET', self::API . '/accounts', [], 'test_connection', fn ($req) => $req->withHeaders(['API-KEY' => (string) $ctx->get('api_key')]));

        return $this->fromResponse($r, 'Connected to Qoyod');
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $contact = fn ($c) => [
            'name' => self::pick($c, ['name', 'organization', 'full_name']), 'vat_number' => self::pick($c, ['tax_number', 'vat_number']),
            'cr_number' => self::pick($c, ['commercial_registration_number', 'cr_number']), 'phone' => self::pick($c, ['phone_number', 'phone', 'mobile']),
            'email' => self::pick($c, ['email']), 'address' => self::pick($c, ['billing_address.address', 'address', 'city']),
        ];
        $doc = fn ($d) => [
            'number' => self::pick($d, ['reference', 'invoice_number', 'bill_number', 'id']), 'party' => self::pick($d, ['contact.name', 'contact_name', 'customer_name', 'vendor_name']),
            'date' => self::date(self::pick($d, ['issue_date', 'date'])), 'due_date' => self::date(self::pick($d, ['due_date'])),
            'total' => self::pick($d, ['total', 'total_amount']), 'tax_amount' => self::pick($d, ['total_tax', 'tax_amount']),
            'paid' => ($t = self::pick($d, ['total', 'total_amount'])) !== null && ($due = self::pick($d, ['due_amount', 'balance'])) !== null ? round((float) $t - (float) $due, 2) : self::pick($d, ['paid_amount']),
            'notes' => 'Qoyod',
        ];
        $open = fn ($d) => (float) (self::pick($d, ['due_amount', 'balance']) ?? 1) > 0
            && !in_array(strtolower((string) ($d['status'] ?? '')), ['paid', 'draft', 'void', 'cancelled'], true);

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) self::pick($a, ['code', 'account_code', 'id']), 'name_ar' => self::pick($a, ['name_ar', 'arabic_name', 'name']),
                'name_en' => self::pick($a, ['name_en', 'english_name', 'name']), 'type' => self::accountType(self::pick($a, ['type', 'account_type', 'category'])),
            ], $this->get($ctx, 'accounts', ['accounts', 'data'])),
            'customers' => array_map($contact, $this->get($ctx, 'customers', ['contacts', 'customers', 'data'])),
            'suppliers' => array_map($contact, $this->get($ctx, 'vendors', ['contacts', 'vendors', 'data'])),
            'open_invoices' => array_map($doc, array_values(array_filter($this->get($ctx, 'invoices', ['invoices', 'data']), $open))),
            'open_bills' => array_map($doc, array_values(array_filter($this->get($ctx, 'bills', ['bills', 'data']), $open))),
        });
    }
}

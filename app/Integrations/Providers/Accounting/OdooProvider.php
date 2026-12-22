<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * Odoo (Community / Enterprise / Odoo Online) over the external JSON-RPC API:
 * POST {url}/jsonrpc — common.authenticate, then object.execute_kw(search_read). Uses an API key as the password.
 */
class OdooProvider extends AccountingProvider
{
    public function key(): string { return 'odoo'; }

    public function name(): array { return ['ar' => 'أودو (Odoo)', 'en' => 'Odoo']; }

    public function description(): array
    {
        return ['ar' => 'استيراد دليل الحسابات والعملاء والموردين والفواتير المفتوحة من أودو.', 'en' => 'Import accounts, customers, vendors and open invoices from Odoo.'];
    }

    public function docsUrl(): ?string { return 'https://www.odoo.com/documentation/17.0/developer/reference/external_api.html'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('url', 'عنوان أودو', 'Odoo URL')->type('url')->required()->help('https://yourcompany.odoo.com'),
            Field::text('database', 'قاعدة البيانات', 'Database')->required(),
            Field::text('username', 'اسم المستخدم (البريد)', 'Username (login email)')->required(),
            Field::secret('api_key', 'مفتاح API', 'API key')->required()->help('Odoo: Preferences → Account Security → New API Key'),
        ];
    }

    private function rpc(ConnectionContext $ctx, string $service, string $method, array $args, string $action)
    {
        $r = $ctx->http()->send('POST', rtrim((string) $ctx->get('url'), '/') . '/jsonrpc', ['json' => [
            'jsonrpc' => '2.0', 'method' => 'call', 'id' => random_int(1, 1_000_000),
            'params' => ['service' => $service, 'method' => $method, 'args' => $args],
        ]], $action);
        if (!$r || !$r->successful()) {
            throw $this->failed($r, 'Odoo ' . $method);
        }
        if ($r->json('error')) {
            throw new \RuntimeException('Odoo: ' . mb_substr((string) ($r->json('error.data.message') ?? $r->json('error.message')), 0, 200));
        }

        return $r->json('result');
    }

    private function uid(ConnectionContext $ctx): int
    {
        $uid = $this->rpc($ctx, 'common', 'authenticate', [$ctx->get('database'), $ctx->get('username'), $ctx->get('api_key'), new \stdClass()], 'authenticate');
        if (!$uid) {
            throw new \RuntimeException('Odoo rejected the username or API key');
        }

        return (int) $uid;
    }

    private function read(ConnectionContext $ctx, int $uid, string $model, array $domain, array $fields): array
    {
        return (array) $this->rpc($ctx, 'object', 'execute_kw', [
            $ctx->get('database'), $uid, $ctx->get('api_key'), $model, 'search_read', [$domain], ['fields' => $fields, 'limit' => self::MAX_ROWS],
        ], 'read ' . $model);
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        try {
            return TestResult::ok('Signed in to Odoo as user #' . $this->uid($ctx));
        } catch (\Throwable $e) {
            return TestResult::fail($e->getMessage());
        }
    }

    public function fetch(ConnectionContext $ctx, string $entity): array
    {
        $this->guard($ctx, $entity);
        $uid = $this->uid($ctx);
        $partner = fn ($p) => is_array($p) ? ($p[1] ?? null) : null;

        return $this->cap(match ($entity) {
            'chart_of_accounts' => array_map(fn ($a) => [
                'code' => (string) $a['code'], 'name_ar' => $a['name'], 'name_en' => $a['name'],
                'type' => self::accountType($a['account_type'] ?? ($a['user_type_id'][1] ?? null)),
            ], $this->read($ctx, $uid, 'account.account', [], ['code', 'name', 'account_type'])),
            'customers', 'suppliers' => array_map(fn ($p) => [
                'name' => $p['name'], 'vat_number' => $p['vat'] ?: null, 'cr_number' => ($p['company_registry'] ?? null) ?: null,
                'phone' => ($p['phone'] ?: $p['mobile']) ?: null, 'email' => $p['email'] ?: null,
                'address' => trim(implode('، ', array_filter([$p['street'] ?? null, $p['city'] ?? null]))) ?: null,
            ], $this->read($ctx, $uid, 'res.partner', [[$entity === 'customers' ? 'customer_rank' : 'supplier_rank', '>', 0]], ['name', 'vat', 'company_registry', 'phone', 'mobile', 'email', 'street', 'city'])),
            'open_invoices', 'open_bills' => array_map(fn ($m) => [
                'number' => $m['name'], 'party' => $partner($m['partner_id']), 'date' => self::date($m['invoice_date'] ?: null),
                'due_date' => self::date($m['invoice_date_due'] ?: null), 'total' => $m['amount_total'], 'tax_amount' => $m['amount_tax'],
                'paid' => round($m['amount_total'] - $m['amount_residual'], 2), 'notes' => 'Odoo',
            ], $this->read($ctx, $uid, 'account.move', [
                ['move_type', '=', $entity === 'open_invoices' ? 'out_invoice' : 'in_invoice'], ['state', '=', 'posted'], ['payment_state', 'in', ['not_paid', 'partial']],
            ], ['name', 'partner_id', 'invoice_date', 'invoice_date_due', 'amount_total', 'amount_tax', 'amount_residual'])),
        });
    }
}

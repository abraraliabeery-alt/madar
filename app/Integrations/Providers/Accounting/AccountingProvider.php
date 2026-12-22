<?php

namespace App\Integrations\Providers\Accounting;

use App\Integrations\Contracts\AccountingSource;
use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;

/** Shared bits of the accounting-system connectors. */
abstract class AccountingProvider extends AbstractProvider implements AccountingSource
{
    public const MAX_ROWS = 20000;

    public function category(): string
    {
        return 'accounting';
    }

    public function importable(): array
    {
        return ['chart_of_accounts', 'customers', 'suppliers', 'open_invoices', 'open_bills'];
    }

    /** Any vendor's account type/class → asset | liability | equity | revenue | expense. */
    public static function accountType(?string $raw): ?string
    {
        $t = strtolower((string) $raw);
        foreach ([
            'equity' => ['equity', 'capital', 'retained'],
            'liability' => ['liabilit', 'payable', 'credit_card', 'creditcard', 'output_tax', 'tax_payable', 'current_liab'],
            'revenue' => ['revenue', 'income', 'sales'],
            'expense' => ['expense', 'cost', 'cogs', 'depreciation', 'overhead', 'direct'],
            'asset' => ['asset', 'bank', 'cash', 'receivable', 'stock', 'inventory', 'prepayment', 'input_tax', 'current', 'fixed'],
        ] as $type => $needles) {
            foreach ($needles as $n) {
                if (str_contains($t, $n)) {
                    return $type;
                }
            }
        }

        return null;
    }

    protected static function date(?string $v): ?string
    {
        if (blank($v)) {
            return null;
        }
        if (preg_match('#/Date\((\d+)#', $v, $m)) {   // Xero's .NET dates
            return gmdate('Y-m-d', (int) ($m[1] / 1000));
        }

        return substr($v, 0, 10);
    }

    protected function cap(array $rows): array
    {
        return array_slice($rows, 0, self::MAX_ROWS);
    }

    protected function guard(ConnectionContext $ctx, string $entity): void
    {
        if (!in_array($entity, $this->importable(), true)) {
            throw new \DomainException('Not available from this system: ' . $entity);
        }
    }

    protected function failed(?\Illuminate\Http\Client\Response $r, string $what): \RuntimeException
    {
        return new \RuntimeException($what . ' failed' . ($r ? ' (HTTP ' . $r->status() . ')' : ' (no response)'));
    }
}

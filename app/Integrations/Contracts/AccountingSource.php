<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;

/**
 * An accounting system the company can migrate from. Rows come back keyed by the migration wizard's
 * field keys and go through the same mapping, validation report, all-or-nothing commit and rollback.
 */
interface AccountingSource
{
    /** Wizard entity keys this source can provide (chart_of_accounts, customers, suppliers, open_invoices, open_bills). */
    public function importable(): array;

    /** @return array<int, array<string, mixed>> */
    public function fetch(ConnectionContext $context, string $entity): array;
}

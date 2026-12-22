<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Several statements in one workbook, one sheet each. */
class FinancialStatementsExport implements WithMultipleSheets
{
    public function __construct(private array $tables, private array $header)
    {
    }

    public function sheets(): array
    {
        return array_map(fn ($t) => new StatementSheet($t, $this->header), array_values($this->tables));
    }
}

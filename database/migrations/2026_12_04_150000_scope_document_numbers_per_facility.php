<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quote, contract and invoice numbers are a company's own sequence
 * (QT-2026-0001 in every company), so they are unique per facility, not platform-wide.
 */
return new class extends Migration
{
    private array $tables = ['quotes' => 'quote_number', 'contracts' => 'contract_number', 'invoices' => 'invoice_number'];

    public function up(): void
    {
        foreach ($this->tables as $table => $column) {
            Schema::table($table, function (Blueprint $t) use ($table, $column) {
                $t->dropUnique("{$table}_{$column}_unique");
                $t->unique(['facility_id', $column], "{$table}_facility_{$column}_unique");
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table => $column) {
            Schema::table($table, function (Blueprint $t) use ($table, $column) {
                $t->dropUnique("{$table}_facility_{$column}_unique");
                $t->unique($column, "{$table}_{$column}_unique");
            });
        }
    }
};

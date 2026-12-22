<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for companies with years of data (hundreds of thousands of invoices, millions of
 * ledger lines). Additive only; each index is skipped when an equivalent one already exists.
 */
return new class extends Migration
{
    private const INDEXES = [
        // ledger: trial balance / statements / account ledger by date
        // (the wide ones are "covering": the report reads the index alone, never the table rows)
        'accounting_entries' => [
            'ae_facility_date_cover' => ['facility_id', 'entry_date', 'account_id', 'entry_type', 'amount'],
            'ae_account_date_cover' => ['account_id', 'entry_date', 'entry_type', 'amount'],
            'ae_facility_type_date_cover' => ['facility_id', 'account_type', 'entry_date', 'entry_type', 'amount', 'account_id', 'reference_type'],
            'ae_facility_reversed_idx' => ['facility_id', 'is_reversed'],
            'ae_facility_id_idx' => ['facility_id', 'id'],
        ],
        // invoices list (newest first), dashboards (status / due), integration API (updated_at cursor)
        'invoices' => [
            'inv_facility_created_idx' => ['facility_id', 'created_at'],
            'inv_facility_open_cover' => ['facility_id', 'deleted_at', 'due_date', 'status', 'invoice_type', 'remaining_amount'],
            'inv_facility_updated_idx' => ['facility_id', 'updated_at', 'id'],
        ],
        'payments' => [
            'pay_facility_date_idx' => ['facility_id', 'payment_date'],
            'pay_facility_deleted_idx' => ['facility_id', 'deleted_at'],
            'pay_facility_updated_idx' => ['facility_id', 'updated_at', 'id'],
        ],
        'contracts' => [
            'con_facility_status_idx' => ['facility_id', 'status'],
        ],
        // project financial report
        'payment_certificates' => [
            'pc_product_party_status_idx' => ['product_id', 'party', 'status', 'kind'],
        ],
        'purchase_orders' => [
            'po_product_status_idx' => ['product_id', 'status'],
        ],
        'employee_attendances' => [
            'att_product_status_idx' => ['product_id', 'status', 'employee_id'],
        ],
        'variation_orders' => [
            'vo_product_status_idx' => ['product_id', 'status'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (!$this->columnsExist($table, $columns) || $this->hasEquivalent($table, $columns)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }

        // Fresh statistics so the optimizer sees the new indexes at once
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'mysql') {
            foreach (array_keys(self::INDEXES) as $table) {
                if (Schema::hasTable($table)) {
                    \Illuminate\Support\Facades\DB::statement('ANALYZE TABLE `' . $table . '`');
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $existing = collect(Schema::getIndexes($table))->pluck('name')->all();
            foreach ($indexes as $name => $columns) {
                if (!in_array($name, $existing, true)) {
                    continue;
                }
                try {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                } catch (\Illuminate\Database\QueryException $e) {
                    // MySQL silently drops its own foreign-key index once one of ours can serve the key;
                    // give the key a single-column index back, then drop ours.
                    if (!str_contains($e->getMessage(), '1553')) {
                        throw $e;
                    }
                    Schema::table($table, fn (Blueprint $t) => $t->index([$columns[0]], $table . '_' . $columns[0] . '_fk_index'));
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }

    private function columnsExist(string $table, array $columns): bool
    {
        foreach ($columns as $c) {
            if (!Schema::hasColumn($table, $c)) {
                return false;
            }
        }

        return true;
    }

    /** An existing index whose leading columns are exactly these ones already serves the same queries. */
    private function hasEquivalent(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (array_slice($index['columns'], 0, count($columns)) === $columns) {
                return true;
            }
        }

        return false;
    }
};

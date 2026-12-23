<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Indexes for the columns pages filter and join on. */
return new class extends Migration
{
    private const INDEXES = [
        // user_id alone, not with facility_id: a user's first company must stay the one they joined first
        'facility_user' => [['user_id'], ['facility_id']],
        'permission_role' => [['role_id'], ['permission_id']],
        'users' => [['facility_id'], ['role_id'], ['phone_number']],
        'roles' => [['facility_id']],
        'appointments' => [['facility_id'], ['user_id']],
        'bookings' => [['user_id'], ['product_id']],
        'comments' => [['product_id'], ['user_id'], ['facility_id']],
        'contracts' => [['product_id'], ['user_id'], ['owner_id']],
        'attributes' => [['category_id']],
        'product_feature' => [['product_id'], ['feature_id']],
        'statusables' => [['statusable_type', 'statusable_id']],
        'task_user' => [['task_id'], ['user_id']],
        'appointment_translations' => [['appointment_id', 'locale']],
        'attribute_translations' => [['attribute_id', 'locale']],
        'contract_translations' => [['contract_id', 'locale']],
        'facility_translations' => [['facility_id', 'locale']],
        'feature_translations' => [['feature_id', 'locale']],
        'task_translations' => [['task_id', 'locale']],
        'package_translations' => [['package_id', 'locale']],
        'daily_report_labour' => [['subcontract_id'], ['boq_item_id']],
        'daily_reports' => [['submitted_by_facility_id']],
        'contract_claims' => [['contract_id']],
        'delay_terms' => [['contract_id'], ['subcontract_id']],
        'retention_release_plans' => [['contract_id'], ['subcontract_id']],
        'payment_certificates' => [['journal_entry_id']],
        'inspections' => [['boq_item_id']],
        'ncrs' => [['subcontract_id'], ['boq_item_id']],
        'inventory_movements' => [['boq_item_id']],
        'petty_cash_transactions' => [['boq_item_id']],
        'project_members' => [['subcontract_id']],
        'stock_counts' => [['warehouse_id']],
        'vouchers' => [['cash_account_id'], ['counter_account_id']],
        'workspace_correspondences' => [['from_facility_id'], ['to_facility_id']],
        'workspace_rfis' => [['from_facility_id'], ['to_facility_id']],
        'payments' => [['transaction_id']],
    ];

    public function up(): void
    {
        foreach ($this->plain() as [$table, $columns]) {
            if ($this->canIndex($table, $columns)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $this->name($table, $columns)));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->plain() as [$table, $columns]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $this->name($table, $columns))) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($this->name($table, $columns)));
            }
        }
    }

    private function plain(): array
    {
        $list = [];
        foreach (self::INDEXES as $table => $sets) {
            foreach ($sets as $columns) {
                $list[] = [$table, $columns];
            }
        }

        return $list;
    }

    private function canIndex(string $table, array $columns): bool
    {
        return Schema::hasTable($table) && Schema::hasColumns($table, $columns)
            && !collect(Schema::getIndexes($table))->contains(fn ($index) => array_slice($index['columns'], 0, count($columns)) === $columns);
    }

    private function name(string $table, array $columns): string
    {
        return substr($table, 0, 30) . '_' . substr(implode('_', $columns), 0, 25) . '_lookup';
    }
};

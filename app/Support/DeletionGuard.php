<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Users, companies and contracts that carry business or financial records are deactivated or
 * cancelled, never deleted: the records must stay. The database refuses the same deletions
 * (restrict foreign keys); this class gives people a clear message first.
 */
class DeletionGuard
{
    /** model => [table => columns that point to it] */
    private const REFERENCES = [
        User::class => [
            'invoices' => ['created_by'],
            'payments' => ['created_by'],
            'accounting_entries' => ['created_by'],
            'journal_entries' => ['created_by'],
            'contracts' => ['created_by', 'user_id', 'owner_id'],
            'offers' => ['created_by'],
            'approvals' => ['requested_by'],
            'site_visits' => ['user_id'],
            'chart_of_accounts' => ['created_by'],
            'accounting_periods' => ['created_by'],
            'tax_rates' => ['created_by'],
            'budgets' => ['created_by'],
            'facilities' => ['owner_user_id'],
        ],
        Facility::class => [
            'invoices' => ['facility_id'],
            'payments' => ['facility_id'],
            'contracts' => ['facility_id'],
            'accounting_entries' => ['facility_id'],
            'journal_entries' => ['facility_id'],
            'vouchers' => ['facility_id'],
            'payroll_runs' => ['facility_id'],
            'payment_certificates' => ['facility_id'],
            'purchase_orders' => ['facility_id'],
            're_sales' => ['facility_id'],
            'vat_returns' => ['facility_id'],
        ],
        Contract::class => [
            'invoices' => ['contract_id'],
            'payments' => ['contract_id'],
            'accounting_entries' => ['contract_id'],
            'payment_certificates' => ['contract_id'],
        ],
    ];

    public static function hasRecords(Model $model): bool
    {
        foreach (self::REFERENCES[$model::class] ?? [] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $model->getKey())->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @throws \DomainException shown to the person as a message (bootstrap/app.php) */
    public static function ensureDeletable(Model $model): void
    {
        if (self::hasRecords($model)) {
            throw new \DomainException(match ($model::class) {
                User::class => __('لا يمكن حذف هذا الحساب لأن عليه سجلات مالية أو تعاقدية يجب الاحتفاظ بها. يمكن إيقاف الحساب بدلا من حذفه.'),
                Facility::class => __('لا يمكن حذف المنشأة لأن عليها سجلات مالية أو عقودا يجب الاحتفاظ بها. أوقف تفعيلها بدلا من حذفها.'),
                default => __('لا يمكن حذف العقد لأن عليه فواتير أو مدفوعات أو قيودا. ألغ العقد بدلا من حذفه.'),
            });
        }
    }
}

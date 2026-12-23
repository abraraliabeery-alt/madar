<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Deleting a user, contract, invoice or company no longer wipes the financial records under it.
 * 2. One account per phone number.
 * No row is deleted or changed, except the new users.phone_key column being filled.
 */
return new class extends Migration
{
    /** [table, column, parent] whose foreign key goes from CASCADE to RESTRICT */
    private const PROTECTED = [
        ['invoices', 'created_by', 'users'], ['payments', 'created_by', 'users'], ['accounting_entries', 'created_by', 'users'],
        ['offers', 'created_by', 'users'], ['approvals', 'requested_by', 'users'], ['site_visits', 'user_id', 'users'],
        ['chart_of_accounts', 'created_by', 'users'], ['accounting_periods', 'created_by', 'users'],
        ['tax_rates', 'created_by', 'users'], ['budgets', 'created_by', 'users'],
        ['invoices', 'contract_id', 'contracts'], ['payments', 'contract_id', 'contracts'], ['accounting_entries', 'contract_id', 'contracts'],
        ['payments', 'invoice_id', 'invoices'],
        ['vouchers', 'facility_id', 'facilities'], ['payroll_runs', 'facility_id', 'facilities'],
        ['payment_certificates', 'facility_id', 'facilities'], ['purchase_orders', 'facility_id', 'facilities'],
        ['vat_returns', 'facility_id', 'facilities'],
    ];

    public function up(): void
    {
        $this->setDeleteRule('restrict');

        if (!Schema::hasColumn('users', 'phone_key')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('phone_key', 20)->nullable()->after('phone_number'));
        }

        // Accounts already sharing a number are kept as they are: the one login already opens
        // (+966… first, then 966…, then 05…, oldest first) holds the number, the others are logged for review.
        $holders = [];
        $repeated = [];
        foreach (DB::table('users')->whereNotNull('phone_number')->orderBy('id')->get(['id', 'phone_number']) as $user) {
            if (!$key = Phone::key($user->phone_number)) {
                continue;
            }
            $rank = str_starts_with($user->phone_number, '+') ? 0 : (str_starts_with($user->phone_number, '966') ? 1 : 2);
            if (isset($holders[$key]) && $holders[$key][0] <= $rank) {
                $repeated[] = $user->id;
                continue;
            }
            if (isset($holders[$key])) {
                $repeated[] = $holders[$key][1];
            }
            $holders[$key] = [$rank, $user->id];
        }
        DB::table('users')->whereNotNull('phone_key')->update(['phone_key' => null]);
        foreach ($holders as $key => [, $id]) {
            DB::table('users')->where('id', $id)->update(['phone_key' => $key]);
        }
        if ($repeated) {
            Log::warning('Accounts sharing a phone number with another account, to review', ['user_ids' => $repeated]);
        }

        if (!Schema::hasIndex('users', ['phone_key'], 'unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->unique('phone_key'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'phone_key')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['phone_key']);
                $table->dropColumn('phone_key');
            });
        }
        $this->setDeleteRule('cascade');
    }

    private function setDeleteRule(string $rule): void
    {
        foreach (self::PROTECTED as [$table, $column, $parent]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $key = collect(Schema::getForeignKeys($table))->first(fn ($fk) => $fk['columns'] === [$column] && $fk['foreign_table'] === $parent);
            if (!$key || $key['on_delete'] === $rule) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($key, $column, $parent, $rule) {
                $blueprint->dropForeign($key['name']);
                $blueprint->foreign($column, $key['name'])->references('id')->on($parent)->onDelete($rule);
            });
        }
    }
};

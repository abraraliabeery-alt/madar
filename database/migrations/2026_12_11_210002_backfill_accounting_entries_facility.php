<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ledger lines without a company take their account's company, so reports can filter the
 * ledger by facility (and use the facility indexes). Only fills empty values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('UPDATE accounting_entries a JOIN chart_of_accounts c ON c.id = a.account_id
                SET a.facility_id = c.facility_id WHERE a.facility_id IS NULL');

            return;
        }
        DB::table('accounting_entries')->whereNull('facility_id')->update([
            'facility_id' => DB::raw('(SELECT facility_id FROM chart_of_accounts WHERE chart_of_accounts.id = accounting_entries.account_id)'),
        ]);
    }

    public function down(): void
    {
        // data fill only; nothing to undo
    }
};

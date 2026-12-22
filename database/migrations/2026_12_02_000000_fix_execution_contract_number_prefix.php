<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * عقود التنفيذ خُلقت ببادئة RENT- قبل إضافة بادئة EXE-
     * يُصحّح الرقم مع الحفاظ على جزء التاريخ والمعرّف
     */
    public function up(): void
    {
        DB::table('contracts')
            ->where('contract_type', 'execution')
            ->where('contract_number', 'like', 'RENT-%')
            ->update([
                'contract_number' => DB::raw("CONCAT('EXE-', SUBSTRING(contract_number, 6))"),
            ]);
    }

    public function down(): void
    {
        DB::table('contracts')
            ->where('contract_type', 'execution')
            ->where('contract_number', 'like', 'EXE-%')
            ->update([
                'contract_number' => DB::raw("CONCAT('RENT-', SUBSTRING(contract_number, 5))"),
            ]);
    }
};

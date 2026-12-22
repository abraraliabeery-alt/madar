<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE contracts MODIFY COLUMN contract_type ENUM('sale','rent','execution') NOT NULL DEFAULT 'rent'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE contracts MODIFY COLUMN contract_type ENUM('sale','rent') NOT NULL DEFAULT 'rent'");
    }
};

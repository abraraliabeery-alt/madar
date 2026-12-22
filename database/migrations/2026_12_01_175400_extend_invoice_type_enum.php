<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY invoice_type ENUM('rent','sale','deposit','commission','refund','purchase','progress_claim','down_payment','retention','variation') NOT NULL DEFAULT 'rent'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY invoice_type ENUM('rent','sale','deposit','commission','refund') NOT NULL DEFAULT 'rent'");
    }
};

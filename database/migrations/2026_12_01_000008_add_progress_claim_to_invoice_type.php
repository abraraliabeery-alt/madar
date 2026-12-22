<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY COLUMN invoice_type ENUM('rent','sale','deposit','commission','refund','purchase','progress_claim') NOT NULL DEFAULT 'sale'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY COLUMN invoice_type ENUM('rent','sale','deposit','commission','refund','purchase') NOT NULL DEFAULT 'sale'");
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ZATCA tax invoice: a standard (B2B) tax invoice must name the buyer and carry
 * the buyer's VAT number when the buyer is VAT-registered; a simplified (B2C)
 * invoice does not. Additive only — existing invoices stay "simplified".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'invoice_kind')) {
                $table->string('invoice_kind', 20)->default('simplified')->after('invoice_type'); // standard | simplified
            }
            if (!Schema::hasColumn('invoices', 'buyer_name')) {
                $table->string('buyer_name')->nullable()->after('invoice_kind');
            }
            if (!Schema::hasColumn('invoices', 'buyer_vat_number')) {
                $table->string('buyer_vat_number', 15)->nullable()->after('buyer_name');
            }
            if (!Schema::hasColumn('invoices', 'buyer_cr_number')) {
                $table->string('buyer_cr_number', 20)->nullable()->after('buyer_vat_number');
            }
            if (!Schema::hasColumn('invoices', 'buyer_address')) {
                $table->string('buyer_address', 500)->nullable()->after('buyer_cr_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['invoice_kind', 'buyer_name', 'buyer_vat_number', 'buyer_cr_number', 'buyer_address']);
        });
    }
};

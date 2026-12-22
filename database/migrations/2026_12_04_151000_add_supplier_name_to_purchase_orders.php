<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A contractor's own local supplier (not a company on the platform): name and phone on the order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('supplier_name')->nullable()->after('supplier_facility_id');
            $table->string('supplier_phone', 30)->nullable()->after('supplier_name');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['supplier_name', 'supplier_phone']);
        });
    }
};

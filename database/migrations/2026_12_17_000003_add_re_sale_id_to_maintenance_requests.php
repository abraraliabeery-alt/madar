<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A maintenance request on a handed-over development unit belongs to the buyer's sale contract (and its warranty). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->foreignId('re_sale_id')->nullable()->after('tenant_id')->constrained('re_sales')->nullOnDelete();
            $table->string('warranty_scope', 20)->nullable()->after('re_sale_id');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('re_sale_id');
            $table->dropColumn('warranty_scope');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leads for contracting companies too: what kind of work and where, and the quotation or
 * tender the lead was converted into.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('project_type', 100)->nullable()->after('interest_type');   // free text per company: villa, fit-out, infrastructure …
            $table->string('location')->nullable()->after('project_type');
            $table->foreignId('quote_id')->nullable()->after('product_id')->constrained('quotes')->nullOnDelete();
            $table->foreignId('facility_tender_id')->nullable()->after('quote_id')->constrained('facility_tenders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facility_tender_id');
            $table->dropConstrainedForeignId('quote_id');
            $table->dropColumn(['project_type', 'location']);
        });
    }
};

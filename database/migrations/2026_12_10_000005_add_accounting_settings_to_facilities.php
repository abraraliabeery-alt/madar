<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company accounting settings:
 *  - accounting_framework: ifrs_full | ifrs_sme (null = ifrs_full, today's behaviour)
 *  - fiscal_year_start_month: 1..12 (null = January)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            if (!Schema::hasColumn('facilities', 'accounting_framework')) {
                $table->string('accounting_framework', 20)->nullable();
            }
            if (!Schema::hasColumn('facilities', 'fiscal_year_start_month')) {
                $table->unsignedTinyInteger('fiscal_year_start_month')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['accounting_framework', 'fiscal_year_start_month']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GOSI 2024 Social Insurance Law: the annuity rate depends on when a Saudi employee
 * was FIRST registered with GOSI (on/after 3 July 2024 → new law). Both columns are
 * optional: with neither set the hire date decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (!Schema::hasColumn('employees', 'gosi_registration_date')) {
                $table->date('gosi_registration_date')->nullable()->after('hire_date');
            }
            if (!Schema::hasColumn('employees', 'gosi_law')) {
                $table->string('gosi_law', 10)->nullable()->after('gosi_registration_date'); // legacy | new | null = derive
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['gosi_registration_date', 'gosi_law']);
        });
    }
};

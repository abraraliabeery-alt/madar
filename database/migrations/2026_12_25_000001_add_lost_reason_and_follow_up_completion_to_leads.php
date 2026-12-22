<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leads: why a lost lead was lost, and when a scheduled follow-up was actually done
 * (a done follow-up stops counting as due).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('lost_reason', 30)->nullable()->after('stage');
        });
        Schema::table('lead_activities', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('follow_up_at');
        });
    }

    public function down(): void
    {
        Schema::table('lead_activities', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('lost_reason');
        });
    }
};

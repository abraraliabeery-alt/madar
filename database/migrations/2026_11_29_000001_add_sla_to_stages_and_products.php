<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_product_lifecycle_stages', function (Blueprint $table) {
            $table->unsignedInteger('sla_hours')->nullable()->after('is_terminal');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('stage_entered_at')->nullable()->after('lifecycle_stage_id');
        });
    }

    public function down(): void
    {
        Schema::table('category_product_lifecycle_stages', function (Blueprint $table) {
            $table->dropColumn('sla_hours');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('stage_entered_at');
        });
    }
};

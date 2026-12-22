<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('re_project_id')->nullable()->after('product_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('installation_orders', function (Blueprint $table) {
            $table->dropIndex(['re_project_id']);
            $table->dropColumn('re_project_id');
        });
    }
};

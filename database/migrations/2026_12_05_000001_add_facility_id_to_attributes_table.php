<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attributes', function (Blueprint $table) {
            // NULL = platform-wide attribute (managed by the platform admin); set = private to that facility
            $table->unsignedBigInteger('facility_id')->nullable()->after('category_id');
            $table->index('facility_id');
            $table->unique(['facility_id', 'key'], 'attributes_facility_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('attributes', function (Blueprint $table) {
            $table->dropUnique('attributes_facility_key_unique');
            $table->dropIndex(['facility_id']);
            $table->dropColumn('facility_id');
        });
    }
};

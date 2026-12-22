<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('tax_number', 30)->nullable()->after('license_number');
            $table->string('commercial_register_number', 30)->nullable()->after('tax_number');
            $table->string('contractor_classification', 100)->nullable()->after('commercial_register_number');
            $table->string('iban', 34)->nullable()->after('contractor_classification');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['tax_number', 'commercial_register_number', 'contractor_classification', 'iban']);
        });
    }
};

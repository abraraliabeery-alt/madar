<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each company's wage-protection (WPS / Mudad) details used to build its salary file. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_wps_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->unique()->constrained('facilities')->cascadeOnDelete();
            $table->string('mol_establishment_number', 30)->nullable();   // رقم المنشأة في الموارد البشرية (مثل 1-123456)
            $table->string('mudad_establishment_id', 30)->nullable();     // رقم المنشأة في منصة مدد إن اختلف
            $table->string('cr_number', 20)->nullable();
            $table->string('bank_name', 100)->nullable();                 // البنك الذي تُصرف منه الرواتب
            $table->string('iban', 34)->nullable();                       // حساب الشركة المصروف منه
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_wps_settings');
    }
};

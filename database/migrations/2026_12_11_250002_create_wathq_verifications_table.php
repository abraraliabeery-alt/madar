<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commercial registrations a company checked at Wathq: shown as a "verified" badge next to the CR number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wathq_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('cr_number', 20);
            $table->string('name')->nullable();
            $table->string('status', 50)->nullable();
            $table->date('expiry_date')->nullable();
            $table->json('data')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at');
            $table->unique(['facility_id', 'cr_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wathq_verifications');
    }
};

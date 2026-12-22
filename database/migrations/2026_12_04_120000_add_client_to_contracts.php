<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A contracting client (project owner) is usually not a user of the platform:
 * keep their name and phone on the contract itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('client_name')->nullable()->after('property_owner_id');
            $table->string('client_phone', 30)->nullable()->after('client_name');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['client_name', 'client_phone']);
        });
    }
};

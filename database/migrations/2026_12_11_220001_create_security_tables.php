<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Two-factor authentication (TOTP), per-company security policy and single sign-on (OIDC). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_two_factor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('secret');                         // encrypted
            $table->text('recovery_codes')->nullable();     // encrypted JSON of hashed codes
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('last_used_step')->nullable();   // a code is accepted once only
            $table->timestamps();
        });

        Schema::create('facility_security_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->unique()->constrained('facilities')->cascadeOnDelete();
            $table->boolean('require_two_factor')->default(false);
            $table->boolean('sso_enabled')->default(false);
            $table->string('sso_provider', 20)->nullable();      // entra | google | oidc
            $table->string('sso_client_id')->nullable();
            $table->text('sso_client_secret')->nullable();      // encrypted
            $table->string('sso_tenant')->nullable();           // Entra tenant id, or Google Workspace domain (hd)
            $table->string('sso_issuer')->nullable();           // generic OIDC issuer URL
            $table->json('sso_domains')->nullable();            // email domains that belong to this company
            $table->boolean('sso_satisfies_two_factor')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('user_sso_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('issuer');
            $table->string('subject');
            $table->string('email')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'issuer', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sso_identities');
        Schema::dropIfExists('facility_security_settings');
        Schema::dropIfExists('user_two_factor');
    }
};

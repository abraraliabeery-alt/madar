<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integration API for enterprise customers: per-company API keys, a request log,
 * idempotent POSTs, and outgoing webhooks with their delivery history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('prefix', 16)->unique();          // shown in the UI (e.g. ak_3f9c1e2a)
            $table->string('token_hash', 64)->unique();      // sha256 of the full token; the token itself is never stored
            $table->json('scopes');
            $table->unsignedInteger('rate_limit_per_minute')->default(120);
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['facility_id', 'revoked_at']);
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->unsignedBigInteger('facility_id')->nullable()->index();
            $table->string('method', 10);
            $table->string('route', 191);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['api_key_id', 'created_at']);
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->constrained('api_keys')->cascadeOnDelete();
            $table->string('idempotency_key', 191);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();   // null while the first request is still running
            $table->longText('response_body')->nullable();
            $table->timestamps();
            $table->unique(['api_key_id', 'idempotency_key']);
        });

        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('url', 2048);
            $table->text('secret');                               // encrypted cast
            $table->json('events');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['facility_id', 'active']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->unsignedBigInteger('facility_id')->index();
            $table->uuid('event_id');                             // same id on every retry: receivers dedupe on it
            $table->string('event', 64);
            $table->json('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('status', 20)->default('pending');    // pending | succeeded | failed
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('response_body')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['webhook_endpoint_id', 'created_at']);
            $table->index(['status', 'next_attempt_at']);
        });

        // Provider platform: one row per (company, provider); facility_id null = platform-level override
        Schema::create('integration_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->nullable()->constrained('facilities')->cascadeOnDelete();
            $table->string('provider', 60);
            $table->text('credentials')->nullable();                 // encrypted:array
            $table->json('settings')->nullable();                    // non-secret options
            $table->string('status', 20)->default('not_configured'); // not_configured | connected | error | disabled
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_checked_at')->nullable();
            $table->json('last_check_result')->nullable();           // {ok, message}
            $table->timestamp('last_sync_at')->nullable();
            $table->json('last_sync_result')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['facility_id', 'provider']);
            $table->index(['provider', 'enabled']);
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_connection_id')->nullable()->constrained('integration_connections')->nullOnDelete();
            $table->unsignedBigInteger('facility_id')->nullable();
            $table->string('provider', 60);
            $table->string('direction', 3)->default('out');         // out | in
            $table->string('action', 100);
            $table->string('status', 10);                            // ok | error
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->text('request_summary')->nullable();             // secrets redacted
            $table->text('response_summary')->nullable();            // secrets redacted
            $table->text('error')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['facility_id', 'created_at']);
            $table->index(['provider', 'created_at']);
            $table->index(['integration_connection_id', 'created_at']);
        });

        // Platform admin can switch off a company's API access (keys stay, every call gets 403)
        Schema::create('integration_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->unique()->constrained('facilities')->cascadeOnDelete();
            $table->string('reason', 255)->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Per-company integration policy set by the platform admin (e.g. on-prem webhooks)
        Schema::create('integration_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->unique()->constrained('facilities')->cascadeOnDelete();
            $table->boolean('allow_private_webhooks')->default(false);   // off by default: SSRF protection
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_policies');
        Schema::dropIfExists('integration_suspensions');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('api_idempotency_keys');
        Schema::dropIfExists('api_request_logs');
        Schema::dropIfExists('api_keys');
    }
};

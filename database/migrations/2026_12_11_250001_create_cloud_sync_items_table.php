<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a cloud-drive connection already holds, so a sync uploads only new files. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_sync_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_connection_id')->constrained('integration_connections')->cascadeOnDelete();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('remote_id', 255);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('synced_at');
            $table->unique(['integration_connection_id', 'source_type', 'source_id'], 'cloud_sync_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_sync_items');
    }
};

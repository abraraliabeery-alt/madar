<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->timestamp('cursor_at');
            $table->json('cursor_ids');
            $table->timestamp('retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_push_devices');
    }
};

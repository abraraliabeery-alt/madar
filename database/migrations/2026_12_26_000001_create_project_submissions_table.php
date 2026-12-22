<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects that owners submit from the public site ("اطرح مشروعك").
 * The platform (acting as broker) reviews each one, then publishes it to the
 * execution marketplace under its own facility. Owner contact details stay here
 * and are never copied to the public execution request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 50);
            $table->string('email')->nullable();
            $table->string('city')->nullable();
            $table->string('project_type')->nullable();
            $table->string('title');
            $table->text('description');
            $table->decimal('budget', 15, 2)->nullable();
            $table->date('due_date')->nullable();
            $table->string('status')->default('new'); // new, contacted, published, rejected
            $table->text('admin_notes')->nullable();
            $table->foreignId('execution_request_id')->nullable()->constrained('execution_requests')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_submissions');
    }
};

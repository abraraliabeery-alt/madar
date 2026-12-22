<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sample requests of a company with the "manufacturing" activity. Product specifics (size, colour, material...)
        // are NOT columns: each company defines them as its own custom fields for the 'sample_order' record type.
        Schema::create('sample_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('client_name')->nullable();
            $table->string('client_phone', 40)->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->boolean('is_free')->default(false);
            $table->string('status', 30)->default('draft');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'status']);
        });

        // Who moved the sample from which stage to which, and when (the timeline on the sample page)
        Schema::create('sample_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_order_id')->constrained('sample_orders')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['sample_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_order_events');
        Schema::dropIfExists('sample_orders');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Installation orders: the company's team installing finished goods at the client's site
        Schema::create('installation_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('client_name')->nullable();
            $table->string('client_phone', 40)->nullable();
            $table->text('site_address')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('scheduled_date')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'status']);
        });

        Schema::create('installation_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installation_order_id')->constrained('installation_orders')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['installation_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_order_events');
        Schema::dropIfExists('installation_orders');
    }
};

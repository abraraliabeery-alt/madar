<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Delivery notes: produced goods leaving the factory to the client (activity: manufacturing)
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('number', 40);
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('client_name')->nullable();
            $table->string('client_phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('driver_name')->nullable();
            $table->string('vehicle_no', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('draft');
            $table->string('received_by')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'status']);
        });

        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained('delivery_notes')->cascadeOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_note_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained('delivery_notes')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['delivery_note_id', 'id']);
        });

        // goods delivered so far per work-order line, so a line can never be over-delivered
        Schema::table('work_order_items', function (Blueprint $table) {
            $table->decimal('delivered_qty', 14, 3)->default(0)->after('produced_qty');
        });
    }

    public function down(): void
    {
        Schema::table('work_order_items', fn (Blueprint $table) => $table->dropColumn('delivered_qty'));
        Schema::dropIfExists('delivery_note_events');
        Schema::dropIfExists('delivery_note_items');
        Schema::dropIfExists('delivery_notes');
    }
};

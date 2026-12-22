<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_work_orders', function (Blueprint $table) {
            $table->id();
            // the contractor ordering the manufacturing
            $table->unsignedBigInteger('requester_facility_id')->index();
            // the partner factory producing it
            $table->unsignedBigInteger('partner_facility_id')->index();
            $table->string('number', 40);
            $table->string('title');
            $table->text('description')->nullable();
            // [{description, unit, quantity}] — kept on the shared document itself
            $table->json('items');
            $table->decimal('agreed_total', 14, 2)->nullable();
            $table->string('status', 20)->default('sent')->index();
            // requester's project the order serves (cost lands there via a cost entry)
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->string('client_name')->nullable();
            $table->date('due_date')->nullable();
            $table->text('partner_note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_work_orders');
    }
};

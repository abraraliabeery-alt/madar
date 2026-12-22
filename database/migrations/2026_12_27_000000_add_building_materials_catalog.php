<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Factory and supplier products on the products table, told apart by their category (system_key, as development
 * projects are): the "مواد البناء" categories with their attributes, the material fields on products, and the quote
 * requests customers send on them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'price_unit')) {
                $table->string('price_unit', 20)->nullable();
            }
            if (!Schema::hasColumn('products', 'min_order_qty')) {
                $table->decimal('min_order_qty', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('products', 'lead_time_days')) {
                $table->unsignedInteger('lead_time_days')->nullable();
            }
            if (!Schema::hasColumn('products', 'availability')) {
                $table->string('availability', 20)->nullable();
            }
            if (!Schema::hasColumn('products', 'price_on_request')) {
                $table->boolean('price_on_request')->default(false);
            }
        });

        if (!Schema::hasTable('material_quote_requests')) {
            Schema::create('material_quote_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name');
                $table->string('phone', 30);
                $table->string('city')->nullable();
                $table->decimal('quantity', 12, 2)->nullable();
                $table->text('notes')->nullable();
                // new, quoted, closed
                $table->string('status', 20)->default('new');
                $table->timestamps();
                $table->index(['facility_id', 'status']);
            });
        }

        \App\Services\MaterialCatalog::ensure();
    }

    public function down(): void
    {
        Schema::dropIfExists('material_quote_requests');
        Schema::table('products', function (Blueprint $table) {
            foreach (['price_unit', 'min_order_qty', 'lead_time_days', 'availability', 'price_on_request'] as $column) {
                if (Schema::hasColumn('products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

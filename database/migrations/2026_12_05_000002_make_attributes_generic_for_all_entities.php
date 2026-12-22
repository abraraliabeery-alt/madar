<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attributes', function (Blueprint $table) {
            // Which record type the field belongs to: 'product' (existing behaviour) or any CustomFields entity
            $table->string('entity_type', 40)->default('product')->after('facility_id');
            $table->decimal('min_value', 20, 4)->nullable();
            $table->decimal('max_value', 20, 4)->nullable();
            $table->index(['facility_id', 'entity_type', 'is_active'], 'attributes_scope_index');
        });

        Schema::create('attribute_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attribute_id')->constrained('attributes')->cascadeOnDelete();
            $table->string('label');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['attribute_id', 'sort']);
        });

        // One typed value per (field, record); each type lives in its own column so filters and reports work
        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id');
            $table->foreignId('attribute_id')->constrained('attributes')->cascadeOnDelete();
            $table->string('entity_type', 40);
            $table->unsignedBigInteger('entity_id');
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 20, 4)->nullable();
            $table->date('value_date')->nullable();
            $table->boolean('value_bool')->nullable();
            $table->foreignId('option_id')->nullable()->constrained('attribute_options')->nullOnDelete();
            $table->timestamps();
            $table->unique(['attribute_id', 'entity_type', 'entity_id'], 'attribute_values_unique');
            $table->index(['entity_type', 'entity_id']);
            $table->index(['facility_id', 'entity_type']);
            $table->index(['attribute_id', 'value_number']);
            $table->index(['attribute_id', 'value_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_values');
        Schema::dropIfExists('attribute_options');
        Schema::table('attributes', function (Blueprint $table) {
            $table->dropIndex('attributes_scope_index');
            $table->dropColumn(['entity_type', 'min_value', 'max_value']);
        });
    }
};

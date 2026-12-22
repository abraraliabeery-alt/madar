<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_recipes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('name');
            $table->string('unit', 30)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['facility_id', 'name']);
        });

        Schema::create('production_recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_recipe_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->string('unit', 30)->nullable();
            // how much of this material one unit of the finished item consumes
            $table->decimal('quantity', 14, 3);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('work_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('recipe_id')->nullable()->after('work_order_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('work_order_items', function (Blueprint $table) {
            $table->dropColumn('recipe_id');
        });
        Schema::dropIfExists('production_recipe_items');
        Schema::dropIfExists('production_recipes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('lifecycle_stage_id')
                ->nullable()
                ->after('parent_id')
                ->constrained('category_product_lifecycle_stages')
                ->nullOnDelete();
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('planned_at')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->decimal('check_in_lat', 10, 7)->nullable();
            $table->decimal('check_in_lng', 10, 7)->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->string('status')->default('planned'); // planned|checked_in|completed|cancelled
            $table->text('notes')->nullable();
            $table->text('report')->nullable();
            $table->timestamps();

            $table->index(['facility_id', 'status']);
            $table->index(['user_id', 'planned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lifecycle_stage_id');
        });
    }
};

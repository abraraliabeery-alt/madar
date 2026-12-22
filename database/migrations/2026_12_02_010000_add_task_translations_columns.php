<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * task_translations was created with only id/timestamps. Give it the columns
     * TaskTranslation already expects (task_id, locale, name, description), on the
     * same base-table + translations-table pattern as the rest of the app.
     */
    public function up(): void
    {
        Schema::table('task_translations', function (Blueprint $table) {
            if (!Schema::hasColumn('task_translations', 'task_id')) {
                $table->unsignedBigInteger('task_id')->nullable()->index()->after('id');
            }
            if (!Schema::hasColumn('task_translations', 'locale')) {
                $table->string('locale', 10)->nullable()->index()->after('task_id');
            }
            if (!Schema::hasColumn('task_translations', 'name')) {
                $table->string('name')->nullable()->after('locale');
            }
            if (!Schema::hasColumn('task_translations', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('task_translations', function (Blueprint $table) {
            $table->dropColumn(['task_id', 'locale', 'name', 'description']);
        });
    }
};

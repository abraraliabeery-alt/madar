<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. user_translations was created as an empty stub (id + timestamps only): give it the user's name and bio per language.
 * 2. Options of list fields (attribute_options.label) get a label per language. attribute_options.label stays as the
 *    option's base label (used when a language has no translation); existing labels are copied into the default language.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_translations', 'user_id')) {
            Schema::table('user_translations', function (Blueprint $table) {
                $table->foreignId('user_id')->after('id')->constrained('users')->cascadeOnDelete();
                $table->string('locale', 10)->after('user_id');
                $table->string('name')->nullable()->after('locale');
                $table->text('info')->nullable()->after('name');
                $table->unique(['user_id', 'locale']);
            });
        }

        if (!Schema::hasTable('attribute_option_translations')) {
            Schema::create('attribute_option_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attribute_option_id')->constrained('attribute_options')->cascadeOnDelete();
                $table->string('locale', 10);
                $table->string('label');
                $table->timestamps();
                $table->unique(['attribute_option_id', 'locale'], 'attr_option_tr_unique');
            });

            $locale = config('app.locale', 'ar');
            $now = now();
            DB::table('attribute_options')->orderBy('id')->chunk(500, function ($options) use ($locale, $now) {
                DB::table('attribute_option_translations')->insert($options->map(fn ($o) => [
                    'attribute_option_id' => $o->id, 'locale' => $locale, 'label' => $o->label, 'created_at' => $now, 'updated_at' => $now,
                ])->all());
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_option_translations');
        if (Schema::hasColumn('user_translations', 'user_id')) {
            Schema::table('user_translations', function (Blueprint $table) {
                $table->dropUnique(['user_id', 'locale']);
                $table->dropConstrainedForeignId('user_id');
                $table->dropColumn(['locale', 'name', 'info']);
            });
        }
    }
};

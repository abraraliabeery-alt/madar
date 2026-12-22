<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company-defined levels of the project tree (e.g. land > project > building > unit > room). Every facility names its
 * own levels; nothing in the code reads a level's name. What a level does comes from its flags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('node_levels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id');
            // Optional stable identifier the company may give a level (from a template); never used to decide behaviour
            $table->string('key', 60)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->string('icon', 60)->nullable();
            $table->boolean('is_active')->default(true);
            // A node of this level is a project: what the projects list, contracts, costs and reports point at
            $table->boolean('is_project_root')->default(false);
            // A node of this level can be sold/leased (it becomes a unit in the books)
            $table->boolean('is_sellable')->default(false);
            // A node of this level carries an area that rolls up the tree
            $table->boolean('has_area')->default(false);
            // Which field holds that area (null = the field keyed "area")
            $table->unsignedBigInteger('area_attribute_id')->nullable();
            $table->timestamps();

            $table->index(['facility_id', 'sort']);
            $table->unique(['facility_id', 'key'], 'node_levels_facility_key_unique');
        });

        Schema::create('node_level_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_level_id')->constrained('node_levels')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('name');
            $table->string('plural_name')->nullable();
            $table->timestamps();
            $table->unique(['node_level_id', 'locale']);
        });

        // Which levels may sit directly under which: the shape of the company's tree
        Schema::create('node_level_children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_id')->constrained('node_levels')->cascadeOnDelete();
            $table->foreignId('child_level_id')->constrained('node_levels')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['level_id', 'child_level_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('level_id')->nullable()->after('parent_id');
            $table->index('level_id');
            $table->index(['facility_id', 'parent_id']);
        });

        Schema::table('attributes', function (Blueprint $table) {
            // A field that belongs to one level of the company's tree (null = by category, as before)
            $table->unsignedBigInteger('level_id')->nullable()->after('category_id');
            $table->index('level_id');
        });

        // Product values now live in the typed attribute_values table; products of no company (personal listings) have none
        Schema::table('attribute_values', function (Blueprint $table) {
            $table->unsignedBigInteger('facility_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('attributes', function (Blueprint $table) {
            $table->dropIndex(['level_id']);
            $table->dropColumn('level_id');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['level_id']);
            $table->dropIndex(['facility_id', 'parent_id']);
            $table->dropColumn('level_id');
        });
        Schema::dropIfExists('node_level_children');
        Schema::dropIfExists('node_level_translations');
        Schema::dropIfExists('node_levels');
    }
};

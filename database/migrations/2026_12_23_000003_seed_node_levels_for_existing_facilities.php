<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every existing company gets its default project levels (as data it can rename or change), its projects and
 * development units take their levels, and the old "building" text of units becomes a node of the tree.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(\App\Services\ProjectHierarchyMigrator::class)->run();

        // Sidebar entry, where the facility menu is managed from the database
        if (Schema::hasTable('menu_items') && DB::table('menu_items')->where('panel', 'facility')->exists()
            && !DB::table('menu_items')->where('panel', 'facility')->where('key', 'node_levels')->exists()) {
            DB::table('menu_items')->insert([
                'panel' => 'facility', 'key' => 'node_levels', 'label_key' => 'مستويات المشاريع', 'route_name' => 'facility.node-levels.index',
                'icon' => 'fas fa-sitemap', 'sort_order' => 141, 'enabled' => true,
                'visibility' => json_encode(['sub' => false, 'group' => 'administration', 'modes' => ['real_estate', 'contracting', 'lifecycle']]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('panel', 'facility')->where('key', 'node_levels')->delete();
        }
        // Units go back directly under their project; the levels and the group nodes are removed
        $groupIds = DB::table('products')->whereNotNull('level_id')
            ->whereIn('level_id', DB::table('node_levels')->whereNull('key')->pluck('id'))->pluck('id');
        foreach ($groupIds as $id) {
            $parent = DB::table('products')->where('id', $id)->value('parent_id');
            DB::table('products')->where('parent_id', $id)->update(['parent_id' => $parent]);
        }
        DB::table('product_translations')->whereIn('product_id', $groupIds)->delete();
        DB::table('products')->whereIn('id', $groupIds)->delete();
        DB::table('products')->update(['level_id' => null]);
        DB::table('attributes')->update(['level_id' => null]);
        DB::table('node_level_children')->delete();
        DB::table('node_level_translations')->delete();
        DB::table('node_levels')->delete();
    }
};

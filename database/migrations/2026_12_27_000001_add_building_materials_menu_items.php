<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sidebar entries for building materials: a contracting company (factory, supplier) lists its products, and every
 * company sees the quote requests customers sent on them; the admin sees all requests.
 */
return new class extends Migration
{
    private const FACILITY = [
        // key, label, route, icon, sort, group, sub, modes
        ['material_products', 'منتجاتي (مواد البناء)', 'facility.products.index', 'fas fa-cubes', 42, 'contracting', false, ['contracting']],
        ['material_quotes', 'طلبات أسعار منتجاتي', 'facility.material-quotes.index', 'fas fa-file-invoice-dollar', 42, 'contracting', false, ['contracting', 'lifecycle']],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('menu_items')) {
            return;
        }
        if (DB::table('menu_items')->where('panel', 'facility')->exists()) {
            foreach (self::FACILITY as [$key, $label, $route, $icon, $sort, $group, $sub, $modes]) {
                if (DB::table('menu_items')->where('panel', 'facility')->where('key', $key)->exists()) {
                    continue;
                }
                DB::table('menu_items')->insert([
                    'panel' => 'facility', 'key' => $key, 'label_key' => $label, 'route_name' => $route, 'icon' => $icon,
                    'sort_order' => $sort, 'enabled' => true,
                    'visibility' => json_encode(['sub' => $sub, 'group' => $group, 'modes' => $modes]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        if (DB::table('menu_items')->where('panel', 'admin')->exists()
            && !DB::table('menu_items')->where('panel', 'admin')->where('key', 'material_quotes')->exists()) {
            DB::table('menu_items')->insert([
                'panel' => 'admin', 'key' => 'material_quotes', 'label_key' => 'طلبات أسعار المواد',
                'route_name' => 'admin.material-quotes.index', 'icon' => 'fas fa-file-invoice-dollar',
                'sort_order' => 999, 'enabled' => true,
                'visibility' => json_encode(['modes' => ['real_estate', 'contracting', 'lifecycle']]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('panel', 'facility')->whereIn('key', ['material_products', 'material_quotes'])->delete();
            DB::table('menu_items')->where('panel', 'admin')->where('key', 'material_quotes')->delete();
        }
    }
};

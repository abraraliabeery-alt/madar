<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Admin sidebar entry for the referrals list (when the admin sidebar is managed in the database). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('menu_items') || !DB::table('menu_items')->where('panel', 'admin')->exists()
            || DB::table('menu_items')->where('panel', 'admin')->where('key', 'referrals')->exists()) {
            return;
        }
        DB::table('menu_items')->insert([
            'panel' => 'admin', 'key' => 'referrals', 'label_key' => 'الإحالات', 'route_name' => 'admin.referrals.index',
            'icon' => 'fas fa-user-plus', 'sort_order' => 999, 'enabled' => true,
            'visibility' => json_encode(['modes' => ['real_estate', 'contracting', 'lifecycle']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('panel', 'admin')->where('key', 'referrals')->delete();
        }
    }
};

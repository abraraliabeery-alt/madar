<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds "مشاريع الملاك" to the admin sidebar when the sidebar is database-managed.
 * When it is not, the built-in sidebar in admin/layouts/app.blade.php already links it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('menu_items') || !DB::table('menu_items')->where('panel', 'admin')->exists()) {
            return;
        }
        if (DB::table('menu_items')->where('panel', 'admin')->where('key', 'project_submissions')->exists()) {
            return;
        }
        DB::table('menu_items')->insert([
            'panel' => 'admin',
            'key' => 'project_submissions',
            'label_key' => 'مشاريع الملاك',
            'route_name' => 'admin.project-submissions.index',
            'icon' => 'fas fa-handshake',
            'sort_order' => 999,
            'enabled' => true,
            'visibility' => json_encode(['modes' => ['contracting', 'lifecycle']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('panel', 'admin')->where('key', 'project_submissions')->delete();
        }
    }
};

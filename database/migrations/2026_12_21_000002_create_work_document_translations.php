<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-locale title/description for manufacturing documents — same pattern as purchase_order_translations. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['work_order_translations' => 'work_orders', 'installation_order_translations' => 'installation_orders', 'sample_order_translations' => 'sample_orders'] as $table => $parent) {
            if (Schema::hasTable($table)) {
                continue;
            }
            $fk = rtrim($parent, 's') . '_id';
            Schema::create($table, function (Blueprint $t) use ($fk, $parent, $table) {
                $t->id();
                $t->foreignId($fk)->constrained($parent)->cascadeOnDelete();
                $t->string('locale', 10);
                $t->string('title');
                $t->text('description')->nullable();
                $t->timestamps();
                $t->unique([$fk, 'locale'], substr($table, 0, 40) . '_loc_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_order_translations');
        Schema::dropIfExists('installation_order_translations');
        Schema::dropIfExists('work_order_translations');
    }
};

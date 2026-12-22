<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-locale texts for facility documents & registries that only kept a single
 * name/title column so far — same pattern as purchase_order_translations: the
 * main column stays a display snapshot, all locales live in the translations
 * table and are edited with the translations-repeater in the forms.
 */
return new class extends Migration
{
    /**
     * table => [fk => [columns]]  (locale + timestamps + unique(fk, locale) added automatically)
     */
    private const TABLES = [
        'supplier_translations' => ['supplier_id' => ['name']],
        'client_translations' => ['client_id' => ['name', 'notes']],
        'quote_translations' => ['quote_id' => ['title', 'notes']],
        'production_recipe_translations' => ['production_recipe_id' => ['name', 'notes']],
        'external_work_order_translations' => ['external_work_order_id' => ['title', 'description']],
        'supplier_rfq_translations' => ['supplier_rfq_id' => ['title', 'description']],
    ];

    private const PARENTS = [
        'supplier_id' => 'suppliers',
        'client_id' => 'clients',
        'quote_id' => 'quotes',
        'production_recipe_id' => 'production_recipes',
        'external_work_order_id' => 'external_work_orders',
        'supplier_rfq_id' => 'supplier_rfqs',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $def) {
            if (Schema::hasTable($table)) {
                continue;
            }
            $fk = array_key_first($def);
            Schema::create($table, function (Blueprint $t) use ($def, $fk, $table) {
                $t->id();
                $t->foreignId($fk)->constrained(self::PARENTS[$fk])->cascadeOnDelete();
                $t->string('locale', 10);
                foreach ($def[$fk] as $col) {
                    $col === 'name' || $col === 'title'
                        ? $t->string($col)
                        : $t->text($col)->nullable();
                }
                $t->timestamps();
                $t->unique([$fk, 'locale'], substr($table, 0, 40) . '_loc_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};

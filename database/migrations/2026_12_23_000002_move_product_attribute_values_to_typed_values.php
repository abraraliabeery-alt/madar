<?php

use App\Support\ProductAttributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product field values move from the text pivot product_attribute_values to the typed attribute_values table
 * (entity_type = 'product'), the same table every other record type already uses. The old table is kept, renamed,
 * so nothing is lost and the move can be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_attribute_values')) {
            return;
        }

        $attributes = DB::table('attributes')->get(['id', 'type'])->keyBy('id');
        $options = DB::table('attribute_options')->get(['id', 'attribute_id', 'label'])->groupBy('attribute_id');
        $facilities = [];

        DB::table('product_attribute_values')->orderBy('id')->chunkById(500, function ($rows) use ($attributes, $options, &$facilities) {
            $missing = $rows->pluck('product_id')->unique()->diff(array_keys($facilities));
            if ($missing->isNotEmpty()) {
                $facilities += DB::table('products')->whereIn('id', $missing)->pluck('facility_id', 'id')->all();
            }
            foreach ($rows as $row) {
                $attribute = $attributes[$row->attribute_id] ?? null;
                if (!$attribute || !array_key_exists($row->product_id, $facilities) || $row->value === null || $row->value === '') {
                    continue;
                }
                $columns = ProductAttributes::typedColumns($attribute->type, (string) $row->value, $options[$attribute->id] ?? collect());
                DB::table('attribute_values')->updateOrInsert(
                    ['attribute_id' => $row->attribute_id, 'entity_type' => 'product', 'entity_id' => $row->product_id],
                    $columns + ['facility_id' => $facilities[$row->product_id], 'created_at' => $row->created_at ?? now(), 'updated_at' => $row->updated_at ?? now()]
                );
            }
        });

        Schema::rename('product_attribute_values', 'product_attribute_values_legacy');
    }

    public function down(): void
    {
        if (!Schema::hasTable('product_attribute_values_legacy')) {
            return;
        }
        Schema::rename('product_attribute_values_legacy', 'product_attribute_values');
        // Values written after the move go back as text
        $known = DB::table('product_attribute_values')->get(['product_id', 'attribute_id'])->map(fn ($r) => $r->product_id . ':' . $r->attribute_id)->flip();
        DB::table('attribute_values')->where('entity_type', 'product')->orderBy('id')->chunkById(500, function ($rows) use ($known) {
            foreach ($rows as $row) {
                if (isset($known[$row->entity_id . ':' . $row->attribute_id])) {
                    continue;
                }
                DB::table('product_attribute_values')->insert([
                    'product_id' => $row->entity_id, 'attribute_id' => $row->attribute_id,
                    'value' => ProductAttributes::displayRow($row), 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                ]);
            }
        });
        DB::table('attribute_values')->where('entity_type', 'product')->delete();
    }
};

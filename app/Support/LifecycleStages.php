<?php

namespace App\Support;

use App\Models\Category;
use App\Models\CategoryProductLifecycleStage;
use App\Models\CategoryProductLifecycleStageTranslation;
use Illuminate\Support\Facades\DB;

/** Gives a category the stages of a set in config/lifecycle_stages.php, and fills in languages its stages lack. */
class LifecycleStages
{
    /** Returns the number of rows added. */
    public static function ensure(Category $category, string $set): int
    {
        $defs = config("lifecycle_stages.{$set}", []);

        return DB::transaction(function () use ($category, $defs) {
            $added = 0;
            $stages = CategoryProductLifecycleStage::where('category_id', $category->id)->get()->keyBy('key');
            if ($stages->isEmpty()) {
                foreach ($defs as $i => $d) {
                    $stages[$d['key']] = CategoryProductLifecycleStage::create([
                        'category_id' => $category->id, 'key' => $d['key'], 'order' => $i + 1,
                        'is_default' => $d['default'] ?? false, 'is_terminal' => $d['terminal'] ?? false, 'sla_hours' => $d['sla'] ?? null,
                    ]);
                    $added++;
                }
            }
            foreach ($defs as $d) {
                $stage = $stages[$d['key']] ?? null;
                if (!$stage) {
                    continue;
                }
                $have = CategoryProductLifecycleStageTranslation::where('stage_id', $stage->id)->pluck('locale')->all();
                foreach ($d['names'] as $locale => $name) {
                    if (!in_array($locale, $have, true)) {
                        CategoryProductLifecycleStageTranslation::create(['stage_id' => $stage->id, 'locale' => $locale, 'name' => $name]);
                        $added++;
                    }
                }
            }

            return $added;
        });
    }

    public static function defaultStageId(Category $category): ?int
    {
        $stages = CategoryProductLifecycleStage::where('category_id', $category->id)->orderBy('order');

        return (clone $stages)->where('is_default', true)->value('id') ?? $stages->value('id');
    }
}

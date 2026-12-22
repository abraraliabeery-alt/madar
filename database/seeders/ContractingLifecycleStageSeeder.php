<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Services\RealEstateCatalog;
use App\Support\LifecycleStages;
use Illuminate\Database\Seeder;

/** Stages for every category (config/lifecycle_stages.php): development projects get their own set, the rest the contracting one. */
class ContractingLifecycleStageSeeder extends Seeder
{
    public function run(): void
    {
        $added = 0;
        foreach (Category::all() as $category) {
            if ($category->system_key === RealEstateCatalog::UNIT) {
                continue;
            }
            $added += LifecycleStages::ensure($category, $category->system_key === RealEstateCatalog::PROJECT ? 'development' : 'contracting');
        }

        $this->command?->info("Lifecycle stages: {$added} rows added.");
    }
}

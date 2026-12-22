<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\CategoryProductLifecycleStage;
use App\Models\Product;
use App\Models\ProductTranslation;
use App\Models\SiteVisit;
use Illuminate\Support\Facades\DB;

$facilityId = 2; // شركة التنفيذ الهندسي المتميزة
$catId = DB::table('categories')->value('id');

$cityId = DB::table('cities')->value('id');
$product = Product::firstOrCreate(
    ['facility_id' => $facilityId, 'parent_id' => null, 'address' => 'حي النرجس - الرياض'],
    ['category_id' => $catId, 'city_id' => $cityId, 'is_active' => true]
);

ProductTranslation::firstOrCreate(
    ['product_id' => $product->id, 'locale' => 'ar'],
    ['title' => 'مشروع فيلا النرجس', 'description' => 'بناء فيلا سكنية - مشروع تجريبي']
);

$firstStage = CategoryProductLifecycleStage::where('category_id', $product->category_id)->orderBy('order')->first();
if ($firstStage && !$product->lifecycle_stage_id) {
    $product->update(['lifecycle_stage_id' => $firstStage->id]);
}

$repId = DB::table('facility_user')
    ->where('facility_id', $facilityId)
    ->whereIn('user_id', DB::table('users')->select('id'))
    ->value('user_id') ?? 2;

SiteVisit::firstOrCreate(
    ['facility_id' => $facilityId, 'product_id' => $product->id, 'user_id' => $repId],
    ['planned_at' => now()->addHours(3), 'status' => 'planned', 'notes' => 'زيارة تفقدية أولى']
);

echo "product #{$product->id} stage: {$firstStage->key} | visit for user #{$repId}\n";

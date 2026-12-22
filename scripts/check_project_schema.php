<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Schema;

echo "=== MODELS ===\n";
foreach (['Project','ProjectTranslation','ProjectAttachment','ProjectCategory','ProjectCategoryTranslation','ProjectStage','ProjectStageAttribute','StageAttribute','CategoryProductLifecycleStage','StageAttributeTranslation','Attribute','ProjectStageAiService'] as $m) {
    $c = 'App\\Models\\' . $m;
    $c2 = 'App\\Services\\' . $m;
    $exists = class_exists($c) ? 'Models\\' : (class_exists($c2) ? 'Services\\' : 'MISSING');
    echo str_pad($m, 40) . $exists . "\n";
}

echo "\n=== TABLES ===\n";
foreach (['projects','project_translations','project_attachments','project_categories','project_category_translations','project_stages','project_stage_attribute','project_attribute','stage_attributes','category_product_lifecycle_stages','category_product_lifecycle_stage_translations','stage_attribute_translations'] as $t) {
    echo str_pad($t, 50) . (Schema::hasTable($t) ? 'YES' : 'NO') . "\n";
}

echo "\n=== stage_attributes COLUMNS ===\n";
if (Schema::hasTable('stage_attributes')) {
    print_r(Schema::getColumnListing('stage_attributes'));
}
echo "\n=== lifecycle stages COLUMNS ===\n";
if (Schema::hasTable('category_product_lifecycle_stages')) {
    print_r(Schema::getColumnListing('category_product_lifecycle_stages'));
}
echo "\n=== execution_requests project_id? ===\n";
echo Schema::hasColumn('execution_requests', 'project_id') ? "has project_id\n" : "no project_id\n";
echo "\n=== products columns check ===\n";
echo Schema::hasColumn('products', 'project_id') ? "has project_id\n" : "no project_id\n";

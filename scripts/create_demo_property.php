<?php

/**
 * Adds one complete sample property ("شقة نموذجية للعرض – حي النرجس") with three images,
 * through the same save code the facility dashboard uses, then makes it visible to visitors.
 *
 * Usage (from the project folder):  php scripts/create_demo_property.php [facility_id]
 * Without facility_id it uses the first facility that has a user who can manage it.
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

function fail(string $msg): void { fwrite(STDERR, "خطأ: $msg\n"); exit(1); }

// Pick the facility and a user whose main facility it is
$wantedFacility = isset($argv[1]) ? (int) $argv[1] : null;
$user = null;
foreach (User::whereIn('primary_role', ['facility', 'facility_user'])->orderBy('id')->get() as $candidate) {
    $facility = $candidate->mainFacility();
    if ($facility && (!$wantedFacility || $facility->id === $wantedFacility)) {
        $user = $candidate;
        break;
    }
}
$user ?: fail('لا توجد منشأة لها مستخدم' . ($wantedFacility ? " (المنشأة $wantedFacility)" : ''));
$facility = $user->mainFacility();

$categoryId = DB::table('category_translations')->where('name', 'شقة')->value('category_id')
    ?? DB::table('categories')->orderBy('id')->value('id');
$cityId = DB::table('cities')->where('slug', 'riyadh')->value('id') ?? DB::table('cities')->orderBy('id')->value('id');
$neighborhoodId = DB::table('neighborhoods')->where('city_id', $cityId)->where('name', 'like', '%النرجس%')->value('id');
$statusId = DB::table('statuses')->orderBy('id')->value('id');
($categoryId && $cityId && $statusId) ?: fail('التصنيفات أو المدن أو الحالات غير موجودة في قاعدة البيانات');

// Basic attributes, matched by their Arabic name for this category
$wanted = ['المساحة' => 165, 'عدد الغرف' => 3, 'عدد الحمامات' => 2, 'عمر العقار' => 2, 'رقم الطابق' => 2, 'عدد المواقف' => 1];
$attributes = [];
foreach (\App\Support\NodeFields::query($facility->id, $categoryId, null)->get() as $attr) {
    $name = $attr->getTranslatedName();
    if (isset($wanted[$name])) {
        $attributes[] = ['attribute_id' => $attr->id, 'value' => $wanted[$name]];
    }
}

// Images: two house photos shipped with the project, plus one generated image
$tmp = sys_get_temp_dir();
$sources = [public_path('assets/assets/hero-smart-home.jpg'), public_path('assets/assets/smart-home.jpg')];
foreach ($sources as $i => $src) {
    file_exists($src) ?: fail("الصورة غير موجودة: $src");
    copy($src, "$tmp/demo" . ($i + 1) . '.jpg');
}
$im = imagecreatetruecolor(1200, 800);
for ($y = 0; $y < 800; $y++) {
    imageline($im, 0, $y, 1200, $y, imagecolorallocate($im, 18 + intdiv($y, 12), 107 - intdiv($y, 20), 97 + intdiv($y, 16)));
}
imagestring($im, 5, 560, 390, 'Photo 3', imagecolorallocate($im, 255, 255, 255));
imagejpeg($im, "$tmp/demo3.jpg", 85);

$title = 'شقة نموذجية للعرض – حي النرجس';
$desc = 'شقة حديثة في حي النرجس شمال الرياض، 3 غرف نوم وصالة ومطبخ مجهز، قريبة من طريق الملك سلمان والخدمات. مناسبة للعائلات.';
$data = array_filter([
    'address' => 'حي النرجس، الرياض',
    'category_id' => $categoryId,
    'city_id' => $cityId,
    'neighborhood_id' => $neighborhoodId,
    'status_id' => $statusId,
    'title' => $title,
    'description' => $desc,
    'translations' => [['locale' => 'ar', 'title' => $title, 'description' => $desc]],
    'attributes' => $attributes ?: null,
    'available_for_sale' => 1,
    'sale_offer' => ['price' => 850000],
], fn ($v) => $v !== null);
$files = [
    'main_image' => new UploadedFile("$tmp/demo1.jpg", 'main.jpg', 'image/jpeg', null, true),
    'image_gallery' => [
        new UploadedFile("$tmp/demo2.jpg", 'g1.jpg', 'image/jpeg', null, true),
        new UploadedFile("$tmp/demo3.jpg", 'g2.jpg', 'image/jpeg', null, true),
    ],
];

Auth::login($user);
$request = Request::create('/facility/products', 'POST', $data, [], $files);
$request->setUserResolver(fn () => $user);
$request->setLaravelSession($app['session']->driver());
$app->instance('request', $request);

$before = Product::where('facility_id', $facility->id)->max('id') ?? 0;
try {
    app(\App\Http\Controllers\Facility\FacilityProductController::class)->store($request);
} catch (Illuminate\Validation\ValidationException $e) {
    fail('بيانات غير صالحة: ' . json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
}

$product = Product::where('facility_id', $facility->id)->where('id', '>', $before)->latest('id')->first();
$product ?: fail('لم يحفظ العقار');
$product->forceFill(['is_active' => 1, 'is_verified' => 1])->save();

$base = rtrim(config('app.url'), '/');
echo "تمت إضافة العقار رقم {$product->id} للمنشأة {$facility->id}\n";
echo "صفحة العقار: {$base}/products/{$product->id}\n";
echo "الصورة الرئيسية: {$base}/{$product->main_image}\n";
foreach ($product->image_gallery ?? [] as $path) {
    echo "صورة المعرض: {$base}/{$path}\n";
}
echo 'ملف الصورة على السيرفر موجود: ' . (file_exists(public_path($product->main_image)) ? 'نعم' : 'لا') . "\n";

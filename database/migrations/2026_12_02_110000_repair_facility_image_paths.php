<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الإصدارات القديمة خزّنت asset() URL كاملة (وبلا /storage/) في
 * logo_path و hero_background_value بدل المسار النسبي على قرص public.
 * نستخرج المسار النسبي من أي قيمة مخزنة كعنوان.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('facilities')->select('id', 'logo_path', 'hero_background_value')->cursor() as $row) {
            $updates = [];
            foreach (['logo_path', 'hero_background_value'] as $col) {
                $value = $row->{$col};
                if (!$value || !str_starts_with($value, 'http')) {
                    continue;
                }
                $path = parse_url($value, PHP_URL_PATH) ?: '';
                $path = ltrim($path, '/');
                // أزل بادئة storage/ إن وُجدت — التخزين الصحيح مسار نسبي بلاها
                if (str_starts_with($path, 'storage/')) {
                    $path = substr($path, strlen('storage/'));
                }
                if ($path && str_contains($path, 'facility-customization/')) {
                    $updates[$col] = $path;
                }
            }
            if ($updates) {
                DB::table('facilities')->where('id', $row->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // لا رجوع — القيم القديمة كانت مكسورة أصلاً
    }
};

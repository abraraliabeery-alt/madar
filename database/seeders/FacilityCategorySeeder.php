<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\FacilityCategory;

class FacilityCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            'مقاول تنفيذ' => 'contracting',
            'مكتب هندسي' => 'contracting',
            'استشاري هندسي' => 'contracting',
            'مطور عقاري' => 'real_estate',
            'مورد' => 'contracting',
            'تشغيل وصيانة' => 'contracting',
            'تصميم داخلي' => 'contracting',
            'إدارة مشاريع' => 'contracting',
            'إشراف هندسي' => 'contracting',
            'مقاولات عامة' => 'contracting',
        ];

        FacilityCategory::query()->whereNotIn('name', array_keys($categories))->delete();

        $order = 1;
        foreach ($categories as $name => $mode) {
            FacilityCategory::updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'description' => null,
                    'icon' => null,
                    'is_active' => true,
                    'is_featured' => $order <= 6,
                    'platform_mode' => $mode,
                    'order' => $order,
                    'sort_order' => $order,
                ]
            );
            $order++;
        }
    }
}

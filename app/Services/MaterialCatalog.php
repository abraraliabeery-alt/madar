<?php

namespace App\Services;

use App\Models\Attribute;
use App\Models\AttributeOption;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Factory and supplier products (marble, ceramic, steel...) live in the products table like properties, the same way
 * development projects do (see RealEstateCatalog): they are told apart by their category.
 *  - category 'building_materials': the main category; every category under it is a material category;
 *  - its sub categories carry their own system_key so they can be created once and get their global attributes.
 * A material has no address, map or rent offer: it has a price per unit, a minimum order, a lead time and availability.
 */
class MaterialCatalog
{
    public const ROOT = 'building_materials';

    /** system_key => [Arabic name, English name] */
    public const SUB_CATEGORIES = [
        'material_marble' => ['رخام وجرانيت', 'Marble and granite'],
        'material_ceramic' => ['سيراميك وبورسلان', 'Ceramic and porcelain'],
        'material_insulation' => ['مواد عزل', 'Insulation'],
        'material_steel' => ['حديد وخرسانة', 'Steel and concrete'],
    ];

    /** Global attributes per sub category: key => [type, Arabic, English, options] */
    public const ATTRIBUTES = [
        'material_marble' => [
            'color' => ['text', 'اللون', 'Color', []],
            'thickness_cm' => ['number', 'السماكة (سم)', 'Thickness (cm)', []],
            'finish' => ['select', 'التشطيب', 'Finish', ['لامع', 'مطفي', 'مصقول', 'خشن']],
            'origin' => ['text', 'بلد المنشأ', 'Country of origin', []],
            'size' => ['text', 'المقاس', 'Size', []],
        ],
    ];

    public const UNITS = ['sqm', 'lm', 'piece', 'ton', 'box', 'kg'];
    public const AVAILABILITY = ['in_stock', 'on_order', 'out_of_stock'];

    public static function unitLabel(?string $unit): string
    {
        return match ($unit) {
            'sqm' => 'م²',
            'lm' => 'متر طولي',
            'piece' => 'قطعة',
            'ton' => 'طن',
            'box' => 'كرتون',
            'kg' => 'كجم',
            default => '',
        };
    }

    public static function unitOptions(): array
    {
        return [
            'sqm' => 'متر مربع (م²)',
            'lm' => 'متر طولي',
            'piece' => 'قطعة',
            'ton' => 'طن',
            'box' => 'كرتون',
            'kg' => 'كيلوجرام',
        ];
    }

    public static function availabilityOptions(): array
    {
        return ['in_stock' => 'متوفر', 'on_order' => 'تحت الطلب', 'out_of_stock' => 'نفد'];
    }

    /** The main category, its sub categories and their attributes, created when missing. Safe to call again. */
    public static function ensure(): Category
    {
        $root = self::category(self::ROOT, ['مواد البناء', 'Building materials'], null);
        foreach (self::SUB_CATEGORIES as $key => $names) {
            $category = self::category($key, $names, $root->id);
            foreach (self::ATTRIBUTES[$key] ?? [] as $attrKey => [$type, $ar, $en, $options]) {
                $attribute = Attribute::where('category_id', $category->id)->whereNull('facility_id')->where('key', $attrKey)->first();
                if (!$attribute) {
                    $attribute = Attribute::create(['category_id' => $category->id, 'facility_id' => null, 'entity_type' => 'product', 'key' => $attrKey, 'type' => $type, 'required' => false, 'is_active' => true, 'show_in_card' => false]);
                    $attribute->translations()->create(['locale' => 'ar', 'name' => $ar]);
                    $attribute->translations()->create(['locale' => 'en', 'name' => $en]);
                }
                foreach ($options as $i => $label) {
                    AttributeOption::firstOrCreate(['attribute_id' => $attribute->id, 'label' => $label], ['sort' => $i]);
                }
            }
        }
        self::forget();

        return $root;
    }

    private static function category(string $key, array $names, ?int $parentId): Category
    {
        $category = Category::where('system_key', $key)->first();
        if (!$category) {
            $category = Category::create(['system_key' => $key, 'parent_id' => $parentId, 'platform_mode' => 'lifecycle', 'is_active' => true]);
            $category->translations()->create(['locale' => 'ar', 'name' => $names[0]]);
            $category->translations()->create(['locale' => 'en', 'name' => $names[1]]);
        }

        return $category;
    }

    /** Ids of the material categories: the root and everything under it (including ones the admin adds later). */
    public static function categoryIds(): array
    {
        if (!Schema::hasColumn('categories', 'system_key')) {
            return [];
        }

        return Cache::remember('material_category_ids', 600, function () {
            $root = Category::where('system_key', self::ROOT)->value('id');
            if (!$root) {
                return [];
            }
            $ids = [$root];
            $level = [$root];
            for ($depth = 0; $level && $depth < 5; $depth++) {
                $level = Category::whereIn('parent_id', $level)->pluck('id')->all();
                $ids = array_merge($ids, $level);
            }

            return array_values(array_unique(array_map('intval', $ids)));
        });
    }

    public static function forget(): void
    {
        Cache::forget('material_category_ids');
    }

    public static function isMaterialCategory($categoryId): bool
    {
        return $categoryId && in_array((int) $categoryId, self::categoryIds(), true);
    }

    /** "180 ر.س / م²" or "السعر عند الطلب" */
    public static function priceLabel($product, ?float $price = null): string
    {
        if ($product->price_on_request || $price === null) {
            return 'السعر عند الطلب';
        }
        $unit = self::unitLabel($product->price_unit);

        return number_format($price, $price == floor($price) ? 0 : 2) . ' ر.س' . ($unit ? ' / ' . $unit : '');
    }
}

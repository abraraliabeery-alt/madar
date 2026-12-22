<?php

namespace App\Services;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;

/**
 * The real-estate development catalogue lives in the existing products / categories / attributes tables:
 *  - category 're_development_project': a development project (Product);
 *  - category 're_development_unit': a unit, a node of the project's tree at a sellable level of the company (directly
 *    under the project or under any node of it: a building, a floor... whatever levels the company defined).
 * Their descriptive fields are global attributes of those categories, so a company can add, rename or hide fields from the
 * attributes screen without code. The books only need the financial profile kept in re_projects / re_units.
 */
class RealEstateCatalog
{
    public const PROJECT = 're_development_project';
    public const UNIT = 're_development_unit';

    /** key => [type, Arabic name, English name] */
    public const PROJECT_ATTRIBUTES = [
        'wafi_license_number' => ['text', 'رقم ترخيص وافي', 'Wafi licence number'],
        'wafi_license_date' => ['text', 'تاريخ ترخيص وافي', 'Wafi licence date'],
        'consultant_name' => ['text', 'الاستشاري المعتمد', 'Certifying consultant'],
        'escrow_bank' => ['text', 'بنك حساب الضمان', 'Escrow bank'],
        'escrow_iban' => ['text', 'آيبان حساب الضمان', 'Escrow IBAN'],
        'land_area' => ['number', 'مساحة الأرض (م²)', 'Land area (m²)'],
        'expected_completion' => ['text', 'تاريخ الإنجاز المتوقع', 'Expected completion'],
    ];

    // Where a unit sits (its building, floor...) is its place in the project tree, not a text field
    public const UNIT_ATTRIBUTES = [
        'unit_type' => ['text', 'نوع الوحدة', 'Unit type'],
        'area' => ['number', 'المساحة (م²)', 'Area (m²)'],
        'listed_price' => ['number', 'سعر البيع المعلن', 'Listed price'],
    ];

    /** @var array<string, Category> */
    protected static array $categories = [];
    /** @var array<string, array<string, int>> category key => attribute key => id */
    protected static array $attributeIds = [];

    public static function category(string $systemKey): Category
    {
        if (isset(self::$categories[$systemKey]) && Category::whereKey(self::$categories[$systemKey]->id)->exists()) {
            return self::$categories[$systemKey];
        }
        $names = $systemKey === self::PROJECT ? ['مشروع تطوير عقاري', 'Development project'] : ['وحدة في مشروع تطوير', 'Development unit'];
        $category = Category::where('system_key', $systemKey)->first();
        if (!$category) {
            $category = Category::create(['system_key' => $systemKey, 'platform_mode' => 'lifecycle', 'is_active' => true]);
            $category->translations()->create(['locale' => 'ar', 'name' => $names[0]]);
            $category->translations()->create(['locale' => 'en', 'name' => $names[1]]);
        }
        unset(self::$attributeIds[$systemKey]);

        return self::$categories[$systemKey] = $category;
    }

    /** key => attribute id for a category, creating the system attributes on first use. */
    public static function attributeIds(string $systemKey): array
    {
        if (isset(self::$attributeIds[$systemKey]) && isset(self::$categories[$systemKey]) && Category::whereKey(self::$categories[$systemKey]->id)->exists()) {
            return self::$attributeIds[$systemKey];
        }
        $category = self::category($systemKey);
        $ids = Attribute::where('category_id', $category->id)->whereNull('facility_id')->pluck('id', 'key')->all();
        foreach ($systemKey === self::PROJECT ? self::PROJECT_ATTRIBUTES : self::UNIT_ATTRIBUTES as $key => [$type, $ar, $en]) {
            if (!isset($ids[$key])) {
                $attribute = Attribute::create(['category_id' => $category->id, 'facility_id' => null, 'entity_type' => 'product', 'key' => $key, 'type' => $type, 'required' => false, 'is_active' => true]);
                $attribute->translations()->create(['locale' => 'ar', 'name' => $ar]);
                $attribute->translations()->create(['locale' => 'en', 'name' => $en]);
                $ids[$key] = $attribute->id;
            }
        }

        return self::$attributeIds[$systemKey] = $ids;
    }

    /** Save attribute values on a product (blank values are removed). Unknown keys are ignored. */
    public static function set(Product $product, string $systemKey, array $values): void
    {
        $ids = self::attributeIds($systemKey);
        $byId = [];
        foreach ($values as $key => $value) {
            if (isset($ids[$key])) {
                $byId[$ids[$key]] = $value === null ? null : (string) $value;
            }
        }
        \App\Support\ProductAttributes::set($product, $byId);
    }

    public static function value(Product $product, string $key): ?string
    {
        $value = $product->getAttributeValueByKey($key);

        return $value === null || $value === '' ? null : (string) $value;
    }

    /** All attribute values of a product, key => value. */
    public static function values(Product $product): array
    {
        $attributes = $product->relationLoaded('attributes') ? $product->getRelation('attributes') : $product->attributes()->get();

        return $attributes->mapWithKeys(fn ($a) => [$a->key => $a->pivot->value])->all();
    }

    /** Title in Arabic and English (the platform reads the current locale). */
    public static function setTitle(Product $product, string $title, ?string $description = null): void
    {
        // The name is written in the language it was typed in; the default language gets it too only while it has no
        // name of its own (so every screen shows a name, and an English name never overwrites the Arabic one)
        $product->translations()->updateOrCreate(['locale' => app()->getLocale()], ['title' => $title, 'description' => $description]);
        $fallback = config('app.fallback_locale', 'ar');
        if ($fallback !== app()->getLocale() && !$product->translations()->where('locale', $fallback)->whereNotNull('title')->where('title', '!=', '')->exists()) {
            $product->translations()->updateOrCreate(['locale' => $fallback], ['title' => $title, 'description' => $description]);
        }
        $product->unsetRelation('translations');
    }
}

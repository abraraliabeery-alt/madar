<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ReProject;
use App\Models\ReSale;
use App\Models\ReUnit;

/**
 * Units of a real-estate development project are sold only through the development sale (transaction tax,
 * Wafi escrow, IFRS 15). Generic sale and rent contracts must not sell such a unit a second time.
 */
class DevelopmentUnits
{
    /** Development project that owns this node: the unit itself, or the project node, or any node of its tree. */
    public static function projectFor(?int $productId): ?ReProject
    {
        if (!$productId) {
            return null;
        }
        $unitProject = ReUnit::where('unit_product_id', $productId)->value('product_id');
        if ($unitProject) {
            return ReProject::where('product_id', $unitProject)->first();
        }
        for ($id = $productId, $depth = 0; $id && $depth < 20; $depth++) {
            if ($project = ReProject::where('product_id', $id)->first()) {
                return $project;
            }
            $id = Product::whereKey($id)->value('parent_id');
        }

        return null;
    }

    /** The live development sale of this unit (reserved, contracted or handed over), if any. */
    public static function activeSale(?int $unitProductId): ?ReSale
    {
        return $unitProductId
            ? ReSale::where('unit_product_id', $unitProductId)->where('status', '!=', 'cancelled')->latest('id')->first()
            : null;
    }

    /** Why a generic sale/rent contract may not be written on this product (null = it may). */
    public static function contractBlockReason(?int $productId, ?string $contractType): ?string
    {
        if (!in_array($contractType, ['sale', 'rent'], true) || !$productId || !ReUnit::where('unit_product_id', $productId)->exists()) {
            return null;
        }
        if ($sale = self::activeSale($productId)) {
            return __('هذه الوحدة لها عقد بيع قائم في التطوير العقاري') . ' (' . $sale->contract_number . ' — ' . (ReSale::statusLabels()[$sale->status] ?? $sale->status) . ') '
                . __('فلا تباع ولا تؤجر بعقد آخر.');
        }
        if ($contractType === 'sale') {
            return __('وحدات مشاريع التطوير تباع من شاشة التطوير العقاري، ففيها ضريبة التصرفات العقارية وحساب الضمان وإثبات الإيراد.');
        }

        return null;
    }
    /**
     * The company's warranty periods in years: set on the development projects screen, else config real_estate.warranty_years
     * (10 years for the structure, 1 year for finishes and installations).
     */
    public static function warrantyYears(int $facilityId): array
    {
        $saved = (array) (\App\Models\FacilitySetting::where('facility_id', $facilityId)->value('options') ?? []);
        $saved = is_string($saved) ? (array) json_decode($saved, true) : $saved;
        $years = (array) ($saved['warranty_years'] ?? []);

        return [
            'structure' => (int) ($years['structure'] ?? config('real_estate.warranty_years.structure', 10)),
            'finishes' => (int) ($years['finishes'] ?? config('real_estate.warranty_years.finishes', 1)),
        ];
    }

    public static function saveWarrantyYears(int $facilityId, int $structure, int $finishes): void
    {
        $setting = \App\Models\FacilitySetting::firstOrNew(['facility_id' => $facilityId]);
        $options = (array) ($setting->options ?? []);
        $options['warranty_years'] = ['structure' => $structure, 'finishes' => $finishes];
        $setting->options = $options;
        $setting->save();
    }

    /**
     * Handed-over units of the company and their buyer's warranty, keyed by unit product id. Warranty years come from
     * config real_estate.warranty_years (structure: 10 years for collapse or defects that threaten stability; installations and finishes: 1 year).
     */
    public static function warranties(int $facilityId): array
    {
        ['structure' => $structure, 'finishes' => $finishes] = self::warrantyYears($facilityId);
        $out = [];
        foreach (ReSale::where('facility_id', $facilityId)->where('status', 'handed_over')->whereNotNull('handed_over_at')->get() as $sale) {
            $structureUntil = $sale->handed_over_at->copy()->addYears($structure);
            $finishesUntil = $sale->handed_over_at->copy()->addYears($finishes);
            $out[$sale->unit_product_id] = [
                'sale_id' => $sale->id,
                'contract' => $sale->contract_number,
                'buyer' => $sale->buyer_name,
                'phone' => $sale->buyer_phone,
                'handed_over' => $sale->handed_over_at->toDateString(),
                'structure_until' => $structureUntil->toDateString(),
                'finishes_until' => $finishesUntil->toDateString(),
                'structure_covered' => today()->lte($structureUntil),
                'finishes_covered' => today()->lte($finishesUntil),
            ];
        }

        return $out;
    }
}

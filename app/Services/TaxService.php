<?php

namespace App\Services;

use App\Models\TaxRate;
use Carbon\Carbon;

/**
 * VAT categories under the Saudi VAT law (ZATCA) and the rate in force.
 *
 * standard: 15% (rate read from the company's tax_rates, VAT type, effective on the date).
 * zero_rated: 0% but taxable — exports, international transport, qualifying medicines, first-time
 *   supply of investment metals (return box 3/4).
 * exempt: no VAT and input VAT on related costs is not recoverable — residential rent, life
 *   insurance, margin-based financial services (box 5); real-estate sales are outside VAT and carry
 *   the 5% Real Estate Transaction Tax (RETT) instead.
 * out_of_scope: not a supply (e.g. compensation, intercompany within a VAT group) — not in the return.
 */
class TaxService
{
    public const CATEGORIES = ['standard', 'zero_rated', 'exempt', 'out_of_scope'];
    public const DEFAULT_RATE = 15.0;

    public static function categoryLabels(): array
    {
        return [
            'standard' => __('خاضع بالنسبة الأساسية'),
            'zero_rated' => __('خاضع بنسبة صفر'),
            'export' => __('تصدير (نسبة صفر — خانة 4)'),
            'exempt' => __('معفى'),
            'out_of_scope' => __('خارج نطاق الضريبة'),
        ];
    }

    /** Standard VAT rate in percent (15) in force on $date for the company. */
    public static function standardRate(int $facilityId, $date = null): float
    {
        $d = Carbon::parse($date ?? today())->toDateString();
        $rate = TaxRate::where('facility_id', $facilityId)->where('tax_type', 'vat')->where('is_active', true)
            ->where('calculation_method', 'percentage')
            ->whereDate('effective_from', '<=', $d)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $d))
            ->orderByDesc('effective_from')->orderByDesc('rate')->value('rate');
        if ($rate === null || (float) $rate <= 0) {
            return self::DEFAULT_RATE;
        }
        $rate = (float) $rate;

        return round($rate <= 1 ? $rate * 100 : $rate, 4);   // stored as 0.15 or 15
    }

    /** Rate (percent) for a VAT category. */
    public static function rateFor(int $facilityId, ?string $category, $date = null): float
    {
        return ($category ?? 'standard') === 'standard' ? self::standardRate($facilityId, $date) : 0.0;
    }

    /** VAT on a net amount. */
    public static function vat(int $facilityId, float $net, ?string $category = 'standard', $date = null): float
    {
        return round($net * self::rateFor($facilityId, $category, $date) / 100, 2);
    }
}

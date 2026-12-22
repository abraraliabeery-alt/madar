<?php

namespace App\Services;

use App\Models\AssetCategory;
use App\Models\AssetDepreciation;
use App\Models\ChartOfAccount;
use App\Models\Equipment;
use App\Models\FixedAsset;
use App\Support\DocumentNumber;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fixed assets register (IAS 16 as endorsed by SOCPA): acquisition at cost, monthly depreciation
 * (straight-line or declining balance down to the residual value) posted Dr depreciation expense /
 * Cr accumulated depreciation by cost centre, and disposal with gain or loss.
 */
class FixedAssetService
{
    public const ACCUMULATED = ['1590', 'مجمع إهلاك الأصول الثابتة', 'Accumulated depreciation', 'asset', 'fixed_asset', 'credit'];
    public const EXPENSE = ['5750', 'مصروف الإهلاك', 'Depreciation expense', 'expense', 'operating_expense', 'debit'];
    public const GAIN = ['4910', 'أرباح بيع أصول ثابتة', 'Gain on disposal of fixed assets', 'revenue', 'other_revenue', 'credit'];
    public const LOSS = ['5910', 'خسائر استبعاد أصول ثابتة', 'Loss on disposal of fixed assets', 'expense', 'operating_expense', 'debit'];

    /** Default categories: code => [Arabic, English, cost account, life in months]. Land is not depreciated. */
    public const DEFAULT_CATEGORIES = [
        'LAND' => ['أراضي', 'Land', '1510', 0],
        'BLDG' => ['مباني وإنشاءات', 'Buildings', '1520', 300],
        'MACH' => ['آليات ومعدات ثقيلة', 'Machinery & heavy equipment', '1530', 120],
        'VEH' => ['سيارات ووسائل نقل', 'Vehicles', '1540', 60],
        'FURN' => ['أثاث وتجهيزات مكتبية', 'Furniture & office equipment', '1550', 120],
        'IT' => ['أجهزة حاسب وتقنية', 'Computers & IT', '1560', 48],
        'TOOL' => ['عدد وأدوات', 'Tools', '1570', 36],
    ];

    public static function ensureAccounts(int $facilityId): void
    {
        foreach ([self::ACCUMULATED, self::EXPENSE, self::GAIN, self::LOSS] as $a) {
            ChartOfAccount::ensure($facilityId, ...$a);
        }
        foreach (self::DEFAULT_CATEGORIES as [$ar, $en, $account]) {
            ChartOfAccount::ensure($facilityId, $account, $ar, $en, 'asset', 'fixed_asset', 'debit');
        }
    }

    public function ensureCategories(int $facilityId): Collection
    {
        self::ensureAccounts($facilityId);
        foreach (self::DEFAULT_CATEGORIES as $code => [$ar, $en, $account, $life]) {
            $cat = AssetCategory::firstOrCreate(['facility_id' => $facilityId, 'code' => $code], [
                'useful_life_months' => $life, 'method' => 'straight_line', 'declining_factor' => 2, 'residual_percent' => 0,
                'cost_account' => $account, 'accumulated_account' => self::ACCUMULATED[0], 'expense_account' => self::EXPENSE[0],
            ]);
            if ($cat->wasRecentlyCreated) {
                $cat->syncTranslations([['locale' => 'ar', 'name' => $ar], ['locale' => 'en', 'name' => $en]], ['name'], 'name');
            }
        }

        return AssetCategory::where('facility_id', $facilityId)->with('translations')->orderBy('code')->get();
    }

    /**
     * Register an asset. funding_account: account credited on acquisition (2100 supplier, 1200 bank),
     * or 'none' when the purchase is already in the books (migrated assets, bought through a PO).
     */
    public function register(int $facilityId, array $data): FixedAsset
    {
        $category = AssetCategory::where('facility_id', $facilityId)->findOrFail($data['asset_category_id']);
        self::ensureAccounts($facilityId);

        return JournalService::batch(function () use ($facilityId, $data, $category) {
            $acquired = Carbon::parse($data['acquisition_date']);
            $start = isset($data['depreciation_start']) ? Carbon::parse($data['depreciation_start'])->startOfMonth()
                : ($acquired->day === 1 ? $acquired->copy() : $acquired->copy()->addMonthNoOverflow()->startOfMonth());
            $cost = round((float) $data['cost'], 2);
            $residual = isset($data['residual_value']) ? round((float) $data['residual_value'], 2) : round($cost * (float) $category->residual_percent / 100, 2);
            $opening = round((float) ($data['opening_accumulated'] ?? 0), 2);
            if ($residual > $cost || $opening > $cost - $residual) {
                throw new \DomainException(__('القيمة المتبقية أو الإهلاك السابق أكبر من التكلفة'));
            }
            $asset = FixedAsset::create([
                'facility_id' => $facilityId,
                'asset_category_id' => $category->id,
                'asset_number' => DocumentNumber::next($facilityId, 'fixed_assets', 'asset_number', 'FA', $acquired->year),
                'serial_number' => $data['serial_number'] ?? null,
                'acquisition_date' => $acquired->toDateString(),
                'depreciation_start' => $start->toDateString(),
                'cost' => $cost,
                'residual_value' => $residual,
                'useful_life_months' => (int) ($data['useful_life_months'] ?? $category->useful_life_months),
                'method' => $data['method'] ?? $category->method,
                'declining_factor' => $data['declining_factor'] ?? $category->declining_factor,
                'opening_accumulated' => $opening,
                'accumulated_depreciation' => $opening,
                'cost_center_id' => $data['cost_center_id'] ?? null,
                'product_id' => $data['product_id'] ?? null,
                'funding_account' => $data['funding_account'] ?? '2100',
                'status' => 'active',
                'created_by' => Auth::id(),
            ]);
            $asset->syncTranslations([['locale' => app()->getLocale(), 'name' => $data['name'], 'notes' => $data['notes'] ?? null]], ['name', 'notes'], 'name');

            if (($data['funding_account'] ?? '2100') !== 'none') {
                $label = __('شراء أصل ثابت') . ' ' . $asset->asset_number . ' — ' . $data['name'];
                $journal = JournalService::postLines($facilityId, $acquired, $label, [
                    ['account_code' => $category->cost_account, 'debit' => $cost, 'cost_center_id' => $asset->cost_center_id],
                    ['account_code' => $asset->funding_account, 'credit' => $cost],
                ], ['reference_type' => 'fixed_asset', 'reference_id' => $asset->id]);
                $asset->update(['acquisition_journal_id' => $journal->id]);
            }
            if (!empty($data['equipment_id'])) {
                Equipment::where('facility_id', $facilityId)->whereKey($data['equipment_id'])->update(['fixed_asset_id' => $asset->id]);
            }

            return $asset->fresh();
        });
    }

    /** Depreciation of one month, given the accumulated depreciation before it. */
    public function monthlyCharge(FixedAsset $asset, Carbon $month, ?float $accumulated = null): float
    {
        $life = (int) $asset->useful_life_months;
        $accumulated ??= (float) $asset->accumulated_depreciation;
        $depreciable = round((float) $asset->cost - (float) $asset->residual_value, 2);
        $left = round($depreciable - $accumulated, 2);
        if ($life <= 0 || $left <= 0 || $month->lt(Carbon::parse($asset->depreciation_start)->startOfMonth())) {
            return 0.0;
        }
        $elapsed = (int) Carbon::parse($asset->depreciation_start)->startOfMonth()->diffInMonths($month->copy()->startOfMonth());
        $monthsLeft = max(1, $life - $elapsed);
        if ($elapsed >= $life - 1) {
            return $left;   // last month of the useful life takes what remains
        }
        if ($asset->method === 'declining_balance') {
            $rate = (float) $asset->declining_factor / ($life / 12);          // annual rate on the book value
            $declining = ((float) $asset->cost - $accumulated) * $rate / 12;
            $straight = $left / $monthsLeft;                                   // switch to straight-line when it gives more
            $charge = max($declining, $straight);
        } else {
            $charge = $depreciable / $life;
        }

        return round(min($charge, $left), 2);
    }

    /**
     * Monthly depreciation run up to $period (YYYY-MM): each month not yet run is posted as one
     * journal dated the month end, Dr expense / Cr accumulated, grouped by account and cost centre.
     */
    public function runDepreciation(int $facilityId, string $period): array
    {
        $target = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay()->startOfMonth();
        $assets = FixedAsset::where('facility_id', $facilityId)->where('status', 'active')->where('useful_life_months', '>', 0)
            ->whereDate('depreciation_start', '<=', $target->copy()->endOfMonth())->with('category', 'translations')->get();
        $posted = [];
        // Months to run: from the earliest month any asset still owes, to the target
        $first = null;
        foreach ($assets as $a) {
            $next = $this->nextMonth($a);
            if ($next->lte($target) && (!$first || $next->lt($first))) {
                $first = $next;
            }
        }
        for ($m = $first?->copy(); $m && $m->lte($target); $m->addMonthNoOverflow()) {
            $journal = $this->postMonth($facilityId, $assets, $m->copy());
            if ($journal) {
                $posted[] = $journal;
            }
        }

        return $posted;
    }

    private function nextMonth(FixedAsset $asset): Carbon
    {
        $last = AssetDepreciation::where('fixed_asset_id', $asset->id)->max('period');

        return $last ? Carbon::createFromFormat('Y-m-d', $last . '-01')->startOfDay()->addMonthNoOverflow() : Carbon::parse($asset->depreciation_start)->startOfMonth();
    }

    private function postMonth(int $facilityId, Collection $assets, Carbon $month)
    {
        $key = $month->format('Y-m');
        $label = __('إهلاك الأصول الثابتة لشهر') . ' ' . $key;

        return JournalService::batch(function () use ($facilityId, $assets, $month, $key, $label) {
            $lines = [];
            $rows = [];
            foreach ($assets as $asset) {
                $asset->refresh();
                if ($asset->status !== 'active' || $this->nextMonth($asset)->format('Y-m') > $month->format('Y-m')
                    || AssetDepreciation::where('fixed_asset_id', $asset->id)->where('period', $key)->exists()) {
                    continue;
                }
                $charge = $this->monthlyCharge($asset, $month);
                if ($charge <= 0) {
                    continue;
                }
                $cat = $asset->category;
                $cc = $asset->cost_center_id ?: ($asset->product_id ? \App\Models\CostCenter::where('facility_id', $facilityId)->where('product_id', $asset->product_id)->value('id') : null);
                $dk = ($cat->expense_account ?: self::EXPENSE[0]) . '|' . $cc;
                $ck = ($cat->accumulated_account ?: self::ACCUMULATED[0]) . '|' . $cc;
                $lines[$dk] = ['account_code' => explode('|', $dk)[0], 'debit' => round(($lines[$dk]['debit'] ?? 0) + $charge, 2), 'cost_center_id' => $cc, 'description' => $label];
                $lines[$ck] = ['account_code' => explode('|', $ck)[0], 'credit' => round(($lines[$ck]['credit'] ?? 0) + $charge, 2), 'cost_center_id' => $cc, 'description' => $label];
                $accumulated = round((float) $asset->accumulated_depreciation + $charge, 2);
                $rows[] = [$asset, $charge, $accumulated];
            }
            if (!$rows) {
                return null;
            }
            $journal = JournalService::postLines($facilityId, $month->copy()->endOfMonth(), $label, array_values($lines), ['reference_type' => 'depreciation_run', 'reference_id' => (int) $month->format('Ym')]);
            foreach ($rows as [$asset, $charge, $accumulated]) {
                AssetDepreciation::create([
                    'facility_id' => $facilityId, 'fixed_asset_id' => $asset->id, 'period' => $key, 'amount' => $charge,
                    'book_value_after' => round((float) $asset->cost - $accumulated, 2), 'journal_entry_id' => $journal->id,
                ]);
                $done = $accumulated >= round((float) $asset->cost - (float) $asset->residual_value, 2) - 0.004;
                $asset->update(['accumulated_depreciation' => $accumulated, 'status' => $done ? 'fully_depreciated' : 'active']);
            }

            return $journal;
        });
    }

    /**
     * Dispose (sell or scrap): depreciation is brought up to the month before, then
     * Dr accumulated depreciation, Dr proceeds account, Cr asset cost, gain or loss for the difference.
     * With $vat, output VAT is charged on the proceeds (sale of a fixed asset is a taxable supply).
     */
    public function dispose(FixedAsset $asset, string $date, float $proceeds, string $proceedsAccount = '1200', bool $vat = false): FixedAsset
    {
        if ($asset->status === 'disposed') {
            throw new \DomainException(__('الأصل مستبعد من قبل'));
        }
        $when = Carbon::parse($date);
        if ($when->lt($asset->acquisition_date)) {
            throw new \DomainException(__('تاريخ الاستبعاد قبل تاريخ الشراء'));
        }
        self::ensureAccounts($asset->facility_id);
        $before = $when->copy()->startOfMonth()->subMonthNoOverflow();
        if ($before->gte(Carbon::parse($asset->depreciation_start)->startOfMonth())) {
            $this->runDepreciation($asset->facility_id, $before->format('Y-m'));
        }

        return JournalService::batch(function () use ($asset, $when, $proceeds, $proceedsAccount, $vat) {
            $asset->refresh();
            $cat = $asset->category;
            $cost = (float) $asset->cost;
            $acc = (float) $asset->accumulated_depreciation;
            $proceeds = round($proceeds, 2);
            $gain = round($proceeds - ($cost - $acc), 2);
            $label = __('استبعاد أصل ثابت') . ' ' . $asset->asset_number . ' — ' . $asset->tr('name');
            $tax = $vat ? round($proceeds * TaxService::standardRate($asset->facility_id) / 100, 2) : 0.0;
            $lines = [
                ['account_code' => $cat->cost_account, 'credit' => $cost, 'cost_center_id' => $asset->cost_center_id],
            ];
            if ($acc > 0) {
                $lines[] = ['account_code' => $cat->accumulated_account ?: self::ACCUMULATED[0], 'debit' => $acc, 'cost_center_id' => $asset->cost_center_id];
            }
            if ($proceeds + $tax > 0) {
                $lines[] = ['account_code' => $proceedsAccount, 'debit' => $proceeds + $tax];
            }
            if ($tax > 0) {
                $lines[] = ['account_code' => '2110', 'credit' => $tax, 'description' => __('ضريبة مخرجات — بيع أصل')];
            }
            if ($gain > 0) {
                $lines[] = ['account_code' => self::GAIN[0], 'credit' => $gain];
            } elseif ($gain < 0) {
                $lines[] = ['account_code' => self::LOSS[0], 'debit' => -$gain, 'cost_center_id' => $asset->cost_center_id];
            }
            $journal = JournalService::postLines($asset->facility_id, $when, $label, $lines, ['reference_type' => 'fixed_asset_disposal', 'reference_id' => $asset->id]);
            $asset->update(['status' => 'disposed', 'disposed_at' => $when->toDateString(), 'disposal_proceeds' => $proceeds, 'disposal_gain_loss' => $gain, 'disposal_journal_id' => $journal->id]);
            Equipment::where('fixed_asset_id', $asset->id)->update(['status' => 'out_of_service']);

            return $asset->fresh();
        });
    }

    /** Register report: cost, accumulated depreciation and book value per asset and per category, as at a date. */
    public function register_report(int $facilityId, ?string $asOf = null): array
    {
        $asOf = $asOf ? Carbon::parse($asOf)->endOfMonth() : now()->endOfMonth();
        $assets = FixedAsset::where('facility_id', $facilityId)->whereDate('acquisition_date', '<=', $asOf)
            ->with(['category.translations', 'translations', 'costCenter.translations', 'equipment'])->orderBy('asset_number')->get();
        $rows = $assets->map(function ($a) use ($asOf) {
            $dep = (float) $a->opening_accumulated + (float) AssetDepreciation::where('fixed_asset_id', $a->id)->where('period', '<=', $asOf->format('Y-m'))->sum('amount');
            $disposed = $a->disposed_at && $a->disposed_at->lte($asOf);

            return (object) [
                'asset' => $a,
                'cost' => $disposed ? 0.0 : (float) $a->cost,
                'accumulated' => $disposed ? 0.0 : round($dep, 2),
                'book_value' => $disposed ? 0.0 : round((float) $a->cost - $dep, 2),
                'disposed' => $disposed,
            ];
        });
        $byCategory = $rows->groupBy(fn ($r) => $r->asset->asset_category_id)->map(fn ($g) => (object) [
            'category' => $g->first()->asset->category,
            'cost' => round($g->sum('cost'), 2), 'accumulated' => round($g->sum('accumulated'), 2), 'book_value' => round($g->sum('book_value'), 2), 'count' => $g->count(),
        ])->values();

        return ['as_of' => $asOf->toDateString(), 'rows' => $rows, 'categories' => $byCategory,
            'totals' => ['cost' => round($rows->sum('cost'), 2), 'accumulated' => round($rows->sum('accumulated'), 2), 'book_value' => round($rows->sum('book_value'), 2)]];
    }
}

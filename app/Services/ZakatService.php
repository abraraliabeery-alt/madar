<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\ZakatAssessment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * الزكاة — Zakat on companies under the ZATCA Zakat Implementing Regulations (2024 rules, indirect method).
 *
 * The zakat base (الوعاء الزكوي) is read from each company's own ledger by account TYPE and CATEGORY
 * (never by fixed codes), so it works with any chart of accounts:
 *
 *   Additions  — paid-up capital and other equity, reserves, retained earnings (incl. prior years' unclosed
 *                results), provisions (opening balance less amounts used in the year), long-term financing
 *                to the extent it funds deductible (non-current) assets, adjusted net profit of the year.
 *   Deductions — net fixed assets (cost less accumulated depreciation), long-term investments, deferred /
 *                capitalised costs and properties held as fixed assets (user-entered: properties under
 *                development held FOR SALE are inventory and are not deductible).
 *
 *   base = additions − deductions, never below the adjusted net profit, never negative.
 *   zakat = base × Saudi/GCC ownership share × rate, where the rate is 2.5% on a Hijri year or
 *           2.5775% (2.5% × 365/354) on a Gregorian year.
 *
 * Every line can be overridden by the user before posting. Posting: Dr zakat expense / Cr zakat payable
 * on the last day of the year, through JournalService (closed periods are respected).
 */
class ZakatService
{
    public const RATE_HIJRI = 0.025;
    public const RATE_GREGORIAN = 0.025775;

    public const EXPENSE = ['5950', 'مصروف الزكاة', 'Zakat expense', 'expense', 'administrative_expense', 'debit'];
    public const PAYABLE = ['2250', 'الزكاة المستحقة', 'Zakat payable', 'liability', 'current_liability', 'credit'];

    /** Line keys in display order, with their side in the base. */
    public const ADDITIONS = ['capital', 'reserves', 'retained_earnings', 'provisions', 'long_term_financing', 'other_additions'];
    public const DEDUCTIONS = ['net_fixed_assets', 'long_term_investments', 'deferred_costs', 'other_deductions'];
    public const PROFIT = ['net_profit', 'profit_adjustments'];

    public static function labels(): array
    {
        return [
            'capital' => __('رأس المال وحقوق الملكية الأخرى'),
            'reserves' => __('الاحتياطيات'),
            'retained_earnings' => __('الأرباح المبقاة (المدورة)'),
            'provisions' => __('المخصصات (رصيد أول المدة ناقصا المستخدم)'),
            'long_term_financing' => __('القروض والتمويل طويل الأجل'),
            'other_additions' => __('إضافات أخرى'),
            'net_fixed_assets' => __('صافي الأصول الثابتة'),
            'long_term_investments' => __('الاستثمارات طويلة الأجل'),
            'deferred_costs' => __('مصروفات مؤجلة وعقارات محتفظ بها كأصول ثابتة'),
            'other_deductions' => __('حسميات أخرى'),
            'net_profit' => __('صافي ربح السنة الدفتري'),
            'profit_adjustments' => __('تعديلات صافي الربح (مصروف الزكاة وغيرها)'),
        ];
    }

    public static function ensureAccounts(int $facilityId): void
    {
        ChartOfAccount::ensure($facilityId, ...self::EXPENSE);
        ChartOfAccount::ensure($facilityId, ...self::PAYABLE);
    }

    public static function rateFor(string $method): float
    {
        return $method === 'hijri' ? self::RATE_HIJRI : self::RATE_GREGORIAN;
    }

    public static function ownershipPct(Facility $facility): float
    {
        $pct = $facility->saudi_ownership_pct;

        return $pct === null ? 100.0 : max(0.0, min(100.0, (float) $pct));
    }

    /** Figures read from the ledger for the year (key => amount, all positive in their role). */
    public function ledgerLines(int $facilityId, int $year): array
    {
        [$from, $to] = FiscalYearService::bounds($year, $facilityId);
        $accounts = ChartOfAccount::where('facility_id', $facilityId)->get()->keyBy('id');
        $dayBefore = Carbon::parse($from)->subDay()->toDateString();

        // Balances at year end exclude this year's closing journal, so the year's result stays in net profit
        $closing = $this->balances($facilityId, $accounts, $to, $from);
        $opening = $this->balances($facilityId, $accounts, $dayBefore, $from);

        $isProvision = fn ($a) => $a->account_type === 'liability' && (
            str_contains((string) $a->account_name_ar, 'مخصص') || stripos((string) $a->account_name_en, 'provision') !== false
        );
        $isReserve = fn ($a) => $a->account_code === FiscalYearService::STATUTORY[0]
            || str_contains((string) $a->account_name_ar, 'احتياطي') || stripos((string) $a->account_name_en, 'reserve') !== false;
        $isRetained = fn ($a) => in_array($a->account_code, [FiscalYearService::RETAINED[0], FiscalYearService::CURRENT[0]], true);

        $sum = function (array $balances, callable $filter, int $sign) use ($accounts) {
            $t = 0.0;
            foreach ($balances as $id => $bal) {
                $a = $accounts->get($id);
                if ($a && $filter($a)) {
                    $t += $sign * $bal;
                }
            }

            return round($t, 2);
        };

        $equity = fn ($a) => $a->account_type === 'equity';
        $plTypes = FiscalYearService::PL_TYPES;

        // Prior years' results never closed into retained earnings still sit in P&L accounts
        $priorUnclosed = $sum($opening, fn ($a) => in_array($a->account_type, $plTypes, true), -1);

        // Provisions: opening balance less what was used (debited) during the year
        $provisionIds = $accounts->filter($isProvision)->keys();
        $used = $provisionIds->isEmpty() ? 0.0 : (float) AccountingEntry::where('facility_id', $facilityId)
            ->whereIn('account_id', $provisionIds)
            ->whereBetween('entry_date', [$from, $to])
            ->where('entry_type', 'debit')
            ->sum('amount');
        $provisions = max(0.0, round($sum($opening, $isProvision, -1) - $used, 2));

        $pl = app(FiscalYearService::class)->profitAndLoss($facilityId, $year);
        // Zakat itself is not a deductible cost for the zakat base: add back what is already booked
        $zakatAccountIds = $accounts->filter(fn ($a) => $a->account_code === self::EXPENSE[0])->keys();
        $zakatBooked = $zakatAccountIds->isEmpty() ? 0.0 : round((float) collect($pl['lines'])
            ->filter(fn ($l) => $zakatAccountIds->contains($l['account']->id))->sum('net'), 2);

        return [
            'capital' => $sum($closing, fn ($a) => $equity($a) && !$isReserve($a) && !$isRetained($a), -1),
            'reserves' => $sum($closing, fn ($a) => $equity($a) && $isReserve($a), -1),
            'retained_earnings' => round($sum($closing, fn ($a) => $equity($a) && $isRetained($a), -1) + $priorUnclosed, 2),
            'provisions' => $provisions,
            'long_term_financing' => $sum($closing, fn ($a) => $a->account_type === 'liability' && $a->account_category === 'long_term_liability' && !$isProvision($a), -1),
            'other_additions' => 0.0,
            'net_fixed_assets' => $sum($closing, fn ($a) => $a->account_category === 'fixed_asset', 1),
            'long_term_investments' => 0.0,
            'deferred_costs' => 0.0,
            'other_deductions' => 0.0,
            'net_profit' => (float) $pl['net_profit'],
            'profit_adjustments' => $zakatBooked,
        ];
    }

    /**
     * Signed (debit − credit) balance per account at $asOf, opening balances included; the closing
     * journal dated inside the year starting $yearFrom is left out.
     */
    private function balances(int $facilityId, Collection $accounts, string $asOf, string $yearFrom): array
    {
        $rows = AccountingEntry::where('accounting_entries.facility_id', $facilityId)
            ->whereDate('accounting_entries.entry_date', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhere('reference_type', '!=', 'year_close')
                ->orWhereDate('entry_date', '<', $yearFrom))
            ->selectRaw("account_id, SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) AS net")
            ->groupBy('account_id')
            ->pluck('net', 'account_id');

        $out = [];
        foreach ($accounts as $id => $a) {
            $opening = (float) ($a->opening_balance ?? 0);
            $opening = $a->normal_balance === 'credit' ? -$opening : $opening;
            $bal = round($opening + (float) ($rows[$id] ?? 0), 2);
            if (abs($bal) >= 0.005) {
                $out[$id] = $bal;
            }
        }

        return $out;
    }

    /** Apply the ZATCA formula to a set of lines. */
    public static function calculate(array $lines, float $ownershipPct, string $method): array
    {
        $v = fn ($k) => (float) ($lines[$k] ?? 0);
        $adjustedProfit = round($v('net_profit') + $v('profit_adjustments'), 2);
        $deductions = round(array_sum(array_map($v, self::DEDUCTIONS)), 2);
        // Long-term financing counts only to the extent it funds deductible assets
        $financing = round(min(max(0, $v('long_term_financing')), max(0, $deductions)), 2);
        $additions = round($v('capital') + $v('reserves') + $v('retained_earnings') + $v('provisions')
            + $financing + $v('other_additions') + $adjustedProfit, 2);
        $base = round($additions - $deductions, 2);
        $base = max($base, $adjustedProfit, 0.0);
        $zakatable = round($base * $ownershipPct / 100, 2);
        $rate = self::rateFor($method);

        return [
            'adjusted_net_profit' => $adjustedProfit,
            'financing_added' => $financing,
            'additions_total' => $additions,
            'deductions_total' => $deductions,
            'zakat_base' => round($base, 2),
            'zakatable_base' => $zakatable,
            'rate' => $rate,
            'zakat_due' => round($zakatable * $rate, 2),
        ];
    }

    /** Compute (or recompute) the draft assessment for a year, keeping or replacing the user's overrides. */
    public function compute(Facility $facility, int $year, string $method = 'gregorian', ?array $overrides = null, ?string $notes = null): ZakatAssessment
    {
        $existing = ZakatAssessment::where('facility_id', $facility->id)->where('fiscal_year', $year)->first();
        if ($existing?->isPosted()) {
            throw new \DomainException(__('إقرار الزكاة لهذه السنة مرحل — اعكس القيد أولا لإعادة الاحتساب'));
        }

        $lines = $this->ledgerLines($facility->id, $year);
        $allowed = array_merge(self::ADDITIONS, self::DEDUCTIONS, self::PROFIT);
        $overrides = $overrides === null ? (array) ($existing?->overrides ?? []) : $overrides;
        $overrides = collect($overrides)->only($allowed)
            ->filter(fn ($v) => $v !== null && $v !== '' && is_numeric($v))
            ->map(fn ($v) => round((float) $v, 2))->all();

        $effective = array_merge($lines, $overrides);
        $pct = self::ownershipPct($facility);
        $calc = self::calculate($effective, $pct, $method);
        [$from, $to] = FiscalYearService::bounds($year, $facility->id);

        return ZakatAssessment::updateOrCreate(
            ['facility_id' => $facility->id, 'fiscal_year' => $year],
            [
                'period_start' => $from, 'period_end' => $to, 'method' => $method, 'rate' => $calc['rate'],
                'lines' => $lines, 'overrides' => $overrides ?: null,
                'adjusted_net_profit' => $calc['adjusted_net_profit'], 'zakat_base' => $calc['zakat_base'],
                'saudi_share_pct' => $pct, 'zakatable_base' => $calc['zakatable_base'], 'zakat_due' => $calc['zakat_due'],
                'status' => 'draft', 'notes' => $notes ?? $existing?->notes,
                'created_by' => $existing?->created_by ?? Auth::id(),
            ]
        );
    }

    /** Effective lines (ledger figures with the user's overrides applied). */
    public static function effectiveLines(ZakatAssessment $a): array
    {
        return array_merge((array) $a->lines, (array) ($a->overrides ?? []));
    }

    public function post(ZakatAssessment $assessment): ZakatAssessment
    {
        return DB::transaction(function () use ($assessment) {
            $a = ZakatAssessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            if ($a->isPosted()) {
                throw new \DomainException(__('إقرار الزكاة مرحل من قبل'));
            }
            if ((float) $a->zakat_due <= 0) {
                throw new \DomainException(__('لا توجد زكاة مستحقة للترحيل'));
            }
            self::ensureAccounts($a->facility_id);
            $label = __('زكاة السنة المالية') . ' ' . $a->fiscal_year;
            $due = (float) $a->zakat_due;
            $journal = JournalService::postLines($a->facility_id, $a->period_end, $label, [
                ['account_code' => self::EXPENSE[0], 'debit' => $due, 'credit' => 0, 'description' => $label],
                ['account_code' => self::PAYABLE[0], 'debit' => 0, 'credit' => $due, 'description' => $label],
            ], ['reference_type' => 'zakat', 'reference_id' => $a->id]);

            $a->update(['status' => 'posted', 'journal_entry_id' => $journal->id, 'posted_at' => now(), 'posted_by' => Auth::id()]);

            return $a->fresh();
        });
    }

    /** Undo a posting: reverse the journal and return the assessment to draft. */
    public function unpost(ZakatAssessment $assessment, ?string $reason = null): ZakatAssessment
    {
        return DB::transaction(function () use ($assessment, $reason) {
            $a = ZakatAssessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            if (!$a->isPosted()) {
                throw new \DomainException(__('الإقرار غير مرحل'));
            }
            if ($a->journal && $a->journal->status === 'posted') {
                JournalService::reverse($a->journal, $reason ?: __('إلغاء ترحيل الزكاة'), $a->period_end);
            }
            $a->update(['status' => 'draft', 'journal_entry_id' => null, 'posted_at' => null, 'posted_by' => null]);

            return $a->fresh();
        });
    }

    /** CSV rows for the zakat return. */
    public static function exportRows(ZakatAssessment $a): array
    {
        $labels = self::labels();
        $lines = self::effectiveLines($a);
        $calc = self::calculate($lines, (float) $a->saudi_share_pct, $a->method);
        $rows = [[__('البند'), __('القيمة من الدفاتر'), __('القيمة المعتمدة')]];
        foreach (array_merge(self::ADDITIONS, self::PROFIT, self::DEDUCTIONS) as $k) {
            $rows[] = [$labels[$k], number_format((float) ($a->lines[$k] ?? 0), 2, '.', ''), number_format((float) ($lines[$k] ?? 0), 2, '.', '')];
        }
        $rows[] = [__('صافي الربح المعدل'), '', number_format($calc['adjusted_net_profit'], 2, '.', '')];
        $rows[] = [__('التمويل المضاف (بحدود الحسميات)'), '', number_format($calc['financing_added'], 2, '.', '')];
        $rows[] = [__('مجموع الإضافات'), '', number_format($calc['additions_total'], 2, '.', '')];
        $rows[] = [__('مجموع الحسميات'), '', number_format($calc['deductions_total'], 2, '.', '')];
        $rows[] = [__('الوعاء الزكوي'), '', number_format($calc['zakat_base'], 2, '.', '')];
        $rows[] = [__('نسبة ملكية السعوديين والخليجيين %'), '', number_format((float) $a->saudi_share_pct, 3, '.', '')];
        $rows[] = [__('الوعاء الخاضع للزكاة'), '', number_format($calc['zakatable_base'], 2, '.', '')];
        $rows[] = [__('النسبة'), '', ($calc['rate'] * 100) . '%'];
        $rows[] = [__('الزكاة المستحقة'), '', number_format($calc['zakat_due'], 2, '.', '')];

        return $rows;
    }
}

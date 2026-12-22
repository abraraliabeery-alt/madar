<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Statement of cash flows by the indirect method (IAS 7).
 *
 * Starts from net profit, adds back non-cash items (depreciation, provisions, disposal gains/losses),
 * adjusts for working-capital changes, then investing (fixed assets) and financing (capital, loans,
 * distributions). Every balance-sheet account is classified, so the net change always reconciles to
 * the movement of cash and bank; the reconciliation is returned with the statement.
 * Opening-balance journals and year-end closing journals are not cash flows and are left out.
 */
class CashFlowStatementService
{
    /** Cash and cash equivalents: cash on hand, petty cash, current accounts at banks (12xx). */
    public static function isCash(ChartOfAccount $a): bool
    {
        // A company that listed its cash & bank accounts (ربط الحسابات) is taken at its word
        $chosen = \App\Support\PostingAccounts::cashAccountIds((int) $a->facility_id);
        if ($chosen !== null) {
            return in_array((int) $a->id, $chosen, true);
        }
        $code = (string) $a->account_code;

        return in_array($code, ['1100', '1160'], true) || str_starts_with($code, '12')
            || (str_starts_with($code, '110') && $a->account_type === 'asset');
    }

    private const DEPRECIATION = ['5750'];
    private const DISPOSAL_GAIN = ['4910'];
    private const DISPOSAL_LOSS = ['5910'];
    /** Provisions whose charge is non-cash (end of service, expected contract losses). */
    private const PROVISIONS = ['2150', '2520'];
    /** Equity accounts that only carry profit (closing) or opening balances. */
    private const NON_CASH_EQUITY = ['3300', '3900'];

    public function statement(int $facilityId, $from, $to): array
    {
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();
        $accounts = ChartOfAccount::where('facility_id', $facilityId)->get()->keyBy('id');

        $movement = $this->netByAccount($facilityId, fn ($q) => $q->whereBetween('accounting_entries.entry_date', [$from, $to]));
        $before = $this->netByAccount($facilityId, fn ($q) => $q->whereDate('accounting_entries.entry_date', '<', $from), true);

        $net = fn (array $codes) => round($accounts->filter(fn ($a) => in_array((string) $a->account_code, $codes, true))->sum(fn ($a) => (float) ($movement[$a->id] ?? 0)), 2);

        $operating = collect();
        $investing = collect();
        $financing = collect();
        $profit = 0.0;
        $nbvChange = 0.0;
        $cashChange = 0.0;
        foreach ($accounts as $a) {
            $d = (float) ($movement[$a->id] ?? 0);   // debit − credit in the period
            if (abs($d) < 0.005) {
                continue;
            }
            $code = (string) $a->account_code;
            $name = $a->account_name ?: $a->account_name_ar;
            if (in_array($a->account_type, FiscalYearService::PL_TYPES, true)) {
                $profit -= $d;
            } elseif (self::isCash($a)) {
                $cashChange += $d;
            } elseif (!\App\Models\ChartOfAccount::isInventoryAccount($a->account_category, $code, (int) $a->facility_id)
                && ($a->account_category === 'fixed_asset' || ($a->account_type === 'asset' && $code >= '1500' && $code < '1600'))) {
                // fixed assets (inventory sits in the 15xx range too but is working capital, not investing)
                $nbvChange += $d;
            } elseif (in_array($code, self::PROVISIONS, true)) {
                $operating->push($this->line(__('مخصصات (غير نقدية)') . ' — ' . $name, -$d, 'adjustment'));
            } elseif (in_array($code, self::NON_CASH_EQUITY, true)) {
                // opening-balance equity / income summary: not a cash flow (0 outside opening/closing journals)
                $operating->push($this->line($name, -$d, 'working_capital'));
            } elseif ($a->account_type === 'equity') {
                $financing->push($this->line(($d < 0 ? __('زيادة') : __('نقص')) . ' — ' . $name, -$d, 'financing'));
            } elseif ($a->account_type === 'liability' && ($a->account_category === 'long_term_liability' || ($code >= '2500' && $code < '3000'))) {
                $financing->push($this->line(($d < 0 ? __('متحصلات') : __('سداد')) . ' — ' . $name, -$d, 'financing'));
            } else {
                $label = $a->account_type === 'asset'
                    ? ($d > 0 ? __('زيادة في') : __('نقص في'))
                    : ($d < 0 ? __('زيادة في') : __('نقص في'));
                $operating->push($this->line($label . ' ' . $name, -$d, 'working_capital'));
            }
        }

        $depreciation = $net(self::DEPRECIATION);
        $gain = -$net(self::DISPOSAL_GAIN);
        $loss = $net(self::DISPOSAL_LOSS);
        $adjustments = collect();
        if (abs($depreciation) >= 0.01) {
            $adjustments->push($this->line(__('الإهلاك'), $depreciation, 'adjustment'));
        }
        if (abs($gain) >= 0.01) {
            $adjustments->push($this->line(__('أرباح بيع أصول ثابتة'), -$gain, 'adjustment'));
        }
        if (abs($loss) >= 0.01) {
            $adjustments->push($this->line(__('خسائر استبعاد أصول ثابتة'), $loss, 'adjustment'));
        }
        $operating = collect([$this->line(__('صافي الربح (الخسارة)'), round($profit, 2), 'profit')])
            ->concat($adjustments)
            ->concat($operating->where('kind', 'adjustment'))
            ->concat($operating->where('kind', 'working_capital')->sortBy('amount'))
            ->values();

        // Fixed assets: purchases less disposal proceeds = −(change in net book value) − depreciation + gain − loss
        $investingNet = round(-$nbvChange - $depreciation + $gain - $loss, 2);
        if (abs($investingNet) >= 0.01) {
            $investing->push($this->line($investingNet < 0 ? __('شراء أصول ثابتة (صافي المتحصلات من الاستبعاد)') : __('متحصلات بيع أصول ثابتة (صافي المشتريات)'), $investingNet, 'investing'));
        }

        $op = round($operating->sum('amount'), 2);
        $inv = round($investing->sum('amount'), 2);
        $fin = round($financing->sum('amount'), 2);
        $beginning = round($accounts->filter(fn ($a) => self::isCash($a))->sum(fn ($a) => (float) ($before[$a->id] ?? 0)), 2);
        $openingInPeriod = $this->openingCash($facilityId, $accounts, $from, $to);
        $beginning = round($beginning + $openingInPeriod, 2);
        $ending = round($beginning + $cashChange, 2);
        $netFlow = round($op + $inv + $fin, 2);

        return [
            'from' => $from,
            'to' => $to,
            'operating' => $operating,
            'investing' => $investing,
            'financing' => $financing,
            'operating_cash_flow' => $op,
            'investing_cash_flow' => $inv,
            'financing_cash_flow' => $fin,
            'net_cash_flow' => $netFlow,
            'beginning_cash' => $beginning,
            'ending_cash' => $ending,
            'cash_movement' => round($cashChange, 2),
            'difference' => round($netFlow - $cashChange, 2),
            'net_profit' => round($profit, 2),
        ];
    }

    private function line(string $description, float $amount, string $kind): object
    {
        return (object) ['description' => $description, 'amount' => round($amount, 2), 'kind' => $kind];
    }

    /** debit − credit per account; opening-balance and closing journals excluded unless $all. */
    private function netByAccount(int $facilityId, callable $dates, bool $all = false): Collection
    {
        $q = AccountingEntry::where('accounting_entries.facility_id', $facilityId);
        $dates($q);
        if (!$all) {
            $q->excludingClosing()
                ->where(fn ($w) => $w->whereNull('accounting_entries.journal_entry_id')
                    ->orWhereNotIn('accounting_entries.journal_entry_id', \App\Models\JournalEntry::where('facility_id', $facilityId)->where('source', 'opening')->select('id')));
        }

        return $q->selectRaw("account_id, SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END) AS net")
            ->groupBy('account_id')->pluck('net', 'account_id');
    }

    /** Cash brought in by an opening-balance journal dated inside the period counts as opening cash. */
    private function openingCash(int $facilityId, Collection $accounts, string $from, string $to): float
    {
        $cashIds = $accounts->filter(fn ($a) => self::isCash($a))->keys();
        if ($cashIds->isEmpty()) {
            return 0.0;
        }

        return (float) AccountingEntry::where('facility_id', $facilityId)->whereBetween('entry_date', [$from, $to])
            ->whereIn('account_id', $cashIds)
            ->whereIn('journal_entry_id', \App\Models\JournalEntry::where('facility_id', $facilityId)->where('source', 'opening')->select('id'))
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END),0) n")->value('n');
    }
}

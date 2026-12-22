<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Year-end close (إقفال السنة المالية): revenue and expense accounts are closed into retained
 * earnings through the income summary (3300), the year's periods are locked, and the year-end
 * balances of the balance-sheet accounts carry into the next year. Opening balances for a company
 * moving onto the system are posted as one balanced opening journal.
 */
class FiscalYearService
{
    public const RETAINED = ['3200', 'الأرباح المبقاة (المرحلة)', 'Retained earnings', 'equity', 'equity', 'credit'];
    public const CURRENT = ['3300', 'أرباح (خسائر) العام الحالي — ملخص الدخل', 'Current year earnings (income summary)', 'equity', 'equity', 'credit'];
    public const OPENING = ['3900', 'حساب وسيط للأرصدة الافتتاحية', 'Opening balance equity', 'equity', 'equity', 'credit'];
    public const STATUTORY = ['3150', 'الاحتياطي النظامي', 'Statutory reserve', 'equity', 'equity', 'credit'];

    /** Revenue / expense type accounts: closed at year end. */
    public const PL_TYPES = ['revenue', 'expense', 'cost_of_sales'];

    public static function ensureAccounts(int $facilityId): void
    {
        foreach ([self::STATUTORY, self::RETAINED, self::CURRENT, self::OPENING] as $a) {
            ChartOfAccount::ensure($facilityId, ...$a);
        }
    }

    /** First month of the company's fiscal year (1 = January). */
    public static function startMonth(?int $facilityId): int
    {
        if (!$facilityId) {
            return 1;
        }
        return \App\Models\Facility::find($facilityId)?->fiscalYearStartMonth() ?? 1;
    }


    /**
     * First and last day of fiscal year $year. A fiscal year is named by the calendar year it starts in:
     * with an April start, fiscal year 2025 runs 2025-04-01 .. 2026-03-31.
     */
    public static function bounds(int $year, ?int $facilityId = null): array
    {
        $m = self::startMonth($facilityId);
        $from = Carbon::create($year, $m, 1);

        return [$from->toDateString(), $from->copy()->addYear()->subDay()->toDateString()];
    }

    /** The fiscal year a date falls in. */
    public static function yearOf($date, ?int $facilityId = null): int
    {
        $d = Carbon::parse($date);
        $m = self::startMonth($facilityId);

        return $d->month >= $m ? $d->year : $d->year - 1;
    }

    /** "2025" for a calendar year, "2025/2026" for a year that spans two calendar years. */
    public static function label(int $year, ?int $facilityId = null): string
    {
        return self::startMonth($facilityId) === 1 ? (string) $year : $year . '/' . ($year + 1);
    }

    /** Years that have postings or a fiscal-year record, newest first, with their status. */
    public function years(int $facilityId): Collection
    {
        $m = self::startMonth($facilityId);
        $withEntries = AccountingEntry::where('facility_id', $facilityId)->selectRaw('DISTINCT YEAR(entry_date) AS y, MONTH(entry_date) AS m')->get()
            ->map(fn ($r) => (int) $r->m >= $m ? (int) $r->y : (int) $r->y - 1);
        $records = FiscalYear::where('facility_id', $facilityId)->get()->keyBy('year');
        $years = $withEntries->merge($records->keys())->push(self::yearOf(now(), $facilityId))->unique()->sortDesc()->values();

        return $years->map(fn ($y) => (object) [
            'year' => $y,
            'label' => self::label($y, $facilityId),
            'record' => $records->get($y),
            'closed' => $records->get($y)?->status === 'closed',
        ]);
    }

    /** Net movement of every revenue/expense account in the year (debit − credit), closing journals excluded. */
    public function profitAndLoss(int $facilityId, int $year): array
    {
        [$from, $to] = self::bounds($year, $facilityId);
        $rows = AccountingEntry::where('accounting_entries.facility_id', $facilityId)
            ->whereBetween('accounting_entries.entry_date', [$from, $to])
            ->join('chart_of_accounts as a', 'a.id', '=', 'accounting_entries.account_id')
            ->whereIn('a.account_type', self::PL_TYPES)
            ->excludingClosing()
            ->selectRaw("accounting_entries.account_id, accounting_entries.cost_center_id,
                SUM(CASE WHEN accounting_entries.entry_type = 'debit' THEN accounting_entries.amount ELSE -accounting_entries.amount END) AS net")
            ->groupBy('accounting_entries.account_id', 'accounting_entries.cost_center_id')
            ->get();
        $accounts = ChartOfAccount::whereIn('id', $rows->pluck('account_id'))->get()->keyBy('id');
        $lines = $rows->filter(fn ($r) => abs((float) $r->net) >= 0.005)->map(fn ($r) => [
            'account' => $accounts->get($r->account_id),
            'cost_center_id' => $r->cost_center_id,
            'net' => round((float) $r->net, 2),
        ])->values();
        $revenue = -$lines->filter(fn ($l) => $l['account']->account_type === 'revenue')->sum('net');
        $expenses = $lines->reject(fn ($l) => $l['account']->account_type === 'revenue')->sum('net');

        return ['lines' => $lines, 'revenue' => round($revenue, 2), 'expenses' => round($expenses, 2), 'net_profit' => round(-$lines->sum('net'), 2)];
    }

    public function close(int $facilityId, int $year): FiscalYear
    {
        self::ensureAccounts($facilityId);
        [$from, $to] = self::bounds($year, $facilityId);

        return DB::transaction(function () use ($facilityId, $year, $from, $to) {
            $fy = FiscalYear::firstOrCreate(['facility_id' => $facilityId, 'year' => $year], ['start_date' => $from, 'end_date' => $to, 'status' => 'open']);
            $fy = FiscalYear::whereKey($fy->id)->lockForUpdate()->first();
            if ($fy->status === 'closed') {
                throw new \DomainException(__('السنة المالية مقفلة من قبل'));
            }
            $later = FiscalYear::where('facility_id', $facilityId)->where('year', '>', $year)->where('status', 'closed')->exists();
            if ($later) {
                throw new \DomainException(__('توجد سنة لاحقة مقفلة — أعد فتحها أولا'));
            }
            $unbalanced = collect(JournalService::integrity($facilityId)['unbalanced'])
                ->filter(fn ($r) => $r->entry_date >= $from && $r->entry_date <= $to);
            if ($unbalanced->isNotEmpty()) {
                throw new \DomainException(__('في السنة قيود غير متوازنة — راجع تقرير سلامة القيود قبل الإقفال') . ' (' . $unbalanced->count() . ')');
            }

            $pl = $this->profitAndLoss($facilityId, $year);
            $journal = null;
            if ($pl['lines']->isNotEmpty()) {
                $current = ChartOfAccount::forCode((int) ($facilityId), self::CURRENT[0]);
                $retained = ChartOfAccount::forCode((int) ($facilityId), self::RETAINED[0]);
                $label = __('قيد إقفال السنة المالية') . ' ' . self::label($year, $facilityId);
                $lines = [];
                foreach ($pl['lines'] as $l) {
                    // Opposite side of the account's net movement brings it to zero for the year
                    $lines[] = ['account' => $l['account'], 'debit' => $l['net'] < 0 ? -$l['net'] : 0, 'credit' => $l['net'] > 0 ? $l['net'] : 0,
                        'cost_center_id' => $l['cost_center_id'], 'description' => $label . ' — ' . $l['account']->account_code];
                }
                $profit = $pl['net_profit'];
                if (abs($profit) >= 0.01) {
                    // Profit through the income summary, then into retained earnings
                    $lines[] = ['account' => $current, 'debit' => $profit < 0 ? -$profit : 0, 'credit' => $profit > 0 ? $profit : 0, 'description' => __('صافي ربح (خسارة) السنة') . ' ' . $year];
                    $lines[] = ['account' => $current, 'debit' => $profit > 0 ? $profit : 0, 'credit' => $profit < 0 ? -$profit : 0, 'description' => __('ترحيل صافي الربح إلى الأرباح المبقاة')];
                    $lines[] = ['account' => $retained, 'debit' => $profit < 0 ? -$profit : 0, 'credit' => $profit > 0 ? $profit : 0, 'description' => __('ترحيل صافي الربح إلى الأرباح المبقاة')];
                }
                AccountingEntry::$bypassPeriodLock = true;
                try {
                    $journal = JournalService::postLines($facilityId, $to, $label, $lines, ['source' => 'closing', 'reference_type' => 'year_close', 'reference_id' => $fy->id]);
                } finally {
                    AccountingEntry::$bypassPeriodLock = false;
                }
            }

            // Lock the year's periods (or create a locked yearly period if the company keeps none)
            $periods = AccountingPeriod::where('facility_id', $facilityId)->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get();
            $statuses = $periods->mapWithKeys(fn ($p) => [$p->id => $p->status])->all();
            if ($periods->isEmpty()) {
                $created = AccountingPeriod::create([
                    'period_name' => __('السنة المالية') . ' ' . self::label($year, $facilityId), 'start_date' => $from, 'end_date' => $to, 'period_type' => 'yearly',
                    'status' => 'locked', 'is_current' => false, 'facility_id' => $facilityId,
                    'created_by' => Auth::id() ?? \App\Models\Facility::whereKey($facilityId)->value('owner_user_id'),
                ]);
                $statuses = [$created->id => '__created'];
            } else {
                AccountingPeriod::whereIn('id', $periods->pluck('id'))->update(['status' => 'locked', 'is_current' => false]);
            }

            $fy->update([
                'status' => 'closed', 'net_profit' => $pl['net_profit'], 'closing_journal_id' => $journal?->id,
                'period_statuses' => $statuses, 'closed_at' => now(), 'closed_by' => Auth::id(),
            ]);

            return $fy->fresh();
        });
    }

    /** Reopen the latest closed year: reverse its closing journal and restore its periods. */
    public function reopen(int $facilityId, int $year): FiscalYear
    {
        return DB::transaction(function () use ($facilityId, $year) {
            $fy = FiscalYear::where('facility_id', $facilityId)->where('year', $year)->lockForUpdate()->firstOrFail();
            if ($fy->status !== 'closed') {
                throw new \DomainException(__('السنة غير مقفلة'));
            }
            if (FiscalYear::where('facility_id', $facilityId)->where('year', '>', $year)->where('status', 'closed')->exists()) {
                throw new \DomainException(__('أعد فتح السنوات اللاحقة أولا'));
            }
            if ($fy->closing_journal_id && ($journal = JournalEntry::find($fy->closing_journal_id)) && $journal->status === 'posted') {
                $lines = $journal->lines()->with('account')->get()->map(fn ($e) => [
                    'account' => $e->account,
                    'debit' => $e->entry_type === 'credit' ? (float) $e->amount : 0,
                    'credit' => $e->entry_type === 'debit' ? (float) $e->amount : 0,
                    'cost_center_id' => $e->cost_center_id,
                    'description' => __('إلغاء إقفال') . ' — ' . $e->description,
                ])->all();
                AccountingEntry::$bypassPeriodLock = true;
                try {
                    $rev = JournalService::postLines($facilityId, $journal->entry_date, __('إعادة فتح السنة المالية') . ' ' . $year, $lines, ['source' => 'closing', 'reference_type' => 'year_close', 'reference_id' => $fy->id]);
                } finally {
                    AccountingEntry::$bypassPeriodLock = false;
                }
                $journal->lines()->update(['is_reversed' => true, 'reversed_at' => now(), 'reversed_by' => Auth::id()]);
                $rev->update(['reversal_of_id' => $journal->id]);
                $journal->update(['status' => 'reversed', 'reversed_by_id' => $rev->id]);
            }
            foreach ((array) $fy->period_statuses as $periodId => $status) {
                $status === '__created'
                    ? AccountingPeriod::whereKey($periodId)->delete()
                    : AccountingPeriod::whereKey($periodId)->update(['status' => $status]);
            }
            $fy->update(['status' => 'open', 'closing_journal_id' => null, 'period_statuses' => null, 'closed_at' => null, 'closed_by' => null]);

            return $fy->fresh();
        });
    }

    /**
     * Balance-sheet accounts at the end of the year = the next year's opening balances.
     * Rows: account, debit, credit (by the sign of debit − credit).
     */
    public function carryForward(int $facilityId, int $year): Collection
    {
        [, $to] = self::bounds($year, $facilityId);
        $sums = AccountingEntry::where('facility_id', $facilityId)->whereDate('entry_date', '<=', $to)
            ->selectRaw("account_id, SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END) AS net")
            ->groupBy('account_id')->pluck('net', 'account_id');

        return ChartOfAccount::where('facility_id', $facilityId)->whereNotIn('account_type', self::PL_TYPES)->orderBy('account_code')->get()
            ->map(function ($a) use ($sums) {
                $opening = (float) $a->opening_balance;
                $net = round(($a->normal_balance === 'credit' ? -$opening : $opening) + (float) ($sums[$a->id] ?? 0), 2);

                return (object) ['account' => $a, 'debit' => $net > 0 ? $net : 0, 'credit' => $net < 0 ? -$net : 0];
            })
            ->filter(fn ($r) => $r->debit > 0 || $r->credit > 0)->values();
    }

    /**
     * Opening balances of a company starting on the system: one balanced opening journal.
     * With $balanceToEquity, any difference goes to the opening-balance equity account (3900).
     */
    public function postOpeningBalances(int $facilityId, string $date, array $lines, bool $balanceToEquity = true): JournalEntry
    {
        self::ensureAccounts($facilityId);
        $normalized = JournalService::normalizeLines($facilityId, $lines);
        $d = round(array_sum(array_column($normalized, 'debit')), 2);
        $c = round(array_sum(array_column($normalized, 'credit')), 2);
        if (abs($d - $c) >= 0.01) {
            if (!$balanceToEquity) {
                JournalService::assertBalanced($normalized);
            }
            $equity = ChartOfAccount::forCode((int) ($facilityId), self::OPENING[0]);
            $normalized[] = ['account' => $equity, 'debit' => $c > $d ? $c - $d : 0, 'credit' => $d > $c ? $d - $c : 0, 'description' => __('فرق الأرصدة الافتتاحية')];
        }

        return JournalService::postLines($facilityId, $date, __('قيد الأرصدة الافتتاحية'), $normalized, ['source' => 'opening', 'reference_type' => 'opening_balance']);
    }
}

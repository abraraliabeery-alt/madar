<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Consolidated reports for a group of companies owned by the same person (توحيد تقارير الشركات).
 * Accounts are matched by their code, so every company's chart lines up line by line;
 * each company keeps its own column next to the group total.
 */
class ConsolidationService
{
    /** Companies this user may consolidate: the ones they own. */
    public function companies(User $user): Collection
    {
        return Facility::where('owner_user_id', $user->id)
            ->orWhereIn('id', $user->facilities()->where('owner_user_id', $user->id)->pluck('facilities.id'))
            ->orderBy('id')->get(['id', 'name', 'owner_user_id']);
    }

    /**
     * Profit and loss (movements between two dates) and balance sheet (balances at the end date)
     * by account code across the chosen companies.
     */
    public function report(Collection $companies, string $from, string $to): array
    {
        $ids = $companies->pluck('id');
        $accounts = ChartOfAccount::whereIn('facility_id', $ids)->get();
        $byId = $accounts->keyBy('id');

        $movements = AccountingEntry::whereIn('facility_id', $ids)->whereBetween('entry_date', [$from, $to])->excludingClosing()
            ->whereIn('account_type', ['revenue', 'expense', 'cost_of_sales'])
            ->selectRaw("facility_id, account_id, SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END) AS net")
            ->groupBy('facility_id', 'account_id')->get();
        $balances = AccountingEntry::whereIn('facility_id', $ids)->whereDate('entry_date', '<=', $to)
            ->selectRaw("facility_id, account_id, SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END) AS net")
            ->groupBy('facility_id', 'account_id')->get();

        $pl = [];
        foreach ($movements as $m) {
            $a = $byId->get($m->account_id);
            if (!$a) {
                continue;
            }
            // revenue shown positive (credit), costs positive (debit)
            $value = $a->account_type === 'revenue' ? -(float) $m->net : (float) $m->net;
            $section = $a->account_type === 'revenue' ? 'revenue' : ($a->account_category === 'cost_of_sales' ? 'cost_of_sales' : 'expenses');
            $this->add($pl, $section, $a, (int) $m->facility_id, $value);
        }

        $bs = [];
        $retained = [];
        foreach ($accounts as $a) {
            $opening = (float) $a->opening_balance;
            if ($opening != 0) {
                $balances->push((object) ['facility_id' => $a->facility_id, 'account_id' => $a->id, 'net' => $a->normal_balance === 'credit' ? -$opening : $opening]);
            }
        }
        foreach ($balances as $b) {
            $a = $byId->get($b->account_id);
            if (!$a) {
                continue;
            }
            $net = (float) $b->net;   // debit − credit
            if (in_array($a->account_type, ['revenue', 'expense', 'cost_of_sales'], true)) {
                // Profit not closed to equity yet shows inside equity
                $retained[(int) $b->facility_id] = ($retained[(int) $b->facility_id] ?? 0) - $net;
                continue;
            }
            $section = $a->account_type === 'asset' ? 'assets' : ($a->account_type === 'liability' ? 'liabilities' : 'equity');
            $this->add($bs, $section, $a, (int) $b->facility_id, $section === 'assets' ? $net : -$net);
        }
        foreach ($retained as $fid => $v) {
            $bs['equity']['__profit']['code'] = '—';
            $bs['equity']['__profit']['name'] = __('أرباح الفترة غير المرحلة');
            $bs['equity']['__profit']['by'][$fid] = round(($bs['equity']['__profit']['by'][$fid] ?? 0) + $v, 2);
        }

        $finish = function (array $sections) use ($ids) {
            $out = [];
            foreach ($sections as $section => $rows) {
                $rows = collect($rows)->map(function ($r) use ($ids) {
                    $r['by'] = $ids->mapWithKeys(fn ($id) => [$id => round($r['by'][$id] ?? 0, 2)])->all();
                    $r['total'] = round(array_sum($r['by']), 2);

                    return $r;
                })->filter(fn ($r) => collect($r['by'])->contains(fn ($v) => abs($v) >= 0.01))->sortBy('code')->values();
                $out[$section] = [
                    'rows' => $rows,
                    'by' => $ids->mapWithKeys(fn ($id) => [$id => round($rows->sum(fn ($r) => $r['by'][$id]), 2)])->all(),
                    'total' => round($rows->sum('total'), 2),
                ];
            }

            return $out;
        };
        $pl = $finish($pl + ['revenue' => [], 'cost_of_sales' => [], 'expenses' => []]);
        $bs = $finish($bs + ['assets' => [], 'liabilities' => [], 'equity' => []]);

        // IFRS 10 B86(c): balances and transactions between group companies are eliminated in full.
        // Accounts flagged intercompany (with a counterparty inside the chosen group, or none) are eliminated.
        $icCodes = $accounts->filter(fn ($a) => $a->is_intercompany && (!$a->counterparty_facility_id || $ids->contains($a->counterparty_facility_id)))
            ->pluck('account_code')->unique()->all();
        $eliminate = function (array &$sections) use ($icCodes) {
            $total = 0.0;
            foreach ($sections as $section => &$data) {
                $sectionElim = 0.0;
                $data['rows'] = $data['rows']->map(function ($r) use ($icCodes, &$sectionElim) {
                    $r['elimination'] = in_array($r['code'], $icCodes, true) ? -$r['total'] : 0.0;
                    $r['consolidated'] = round($r['total'] + $r['elimination'], 2);
                    $sectionElim += $r['elimination'];

                    return $r;
                });
                $data['elimination'] = round($sectionElim, 2);
                $data['consolidated'] = round($data['total'] + $sectionElim, 2);
                $total += $sectionElim;
            }

            return $total;
        };
        $eliminate($pl);
        $eliminate($bs);

        $net = $ids->mapWithKeys(fn ($id) => [$id => round($pl['revenue']['by'][$id] - $pl['cost_of_sales']['by'][$id] - $pl['expenses']['by'][$id], 2)])->all();
        $netConsolidated = round($pl['revenue']['consolidated'] - $pl['cost_of_sales']['consolidated'] - $pl['expenses']['consolidated'], 2);
        // Intercompany balances that don't match each other (one side booked, the other not) are shown, not hidden
        $icDifference = round($bs['assets']['elimination'] - $bs['liabilities']['elimination'] - $bs['equity']['elimination'], 2);
        $plDifference = round($netConsolidated - round(array_sum($net), 2), 2);

        return [
            'companies' => $companies,
            'pl' => $pl,
            'bs' => $bs,
            'net' => $net,
            'net_total' => round(array_sum($net), 2),
            'net_consolidated' => $netConsolidated,
            'intercompany_codes' => $icCodes,
            'intercompany_difference' => $icDifference,
            'intercompany_pl_difference' => $plDifference,
            'balanced' => abs($bs['assets']['total'] - $bs['liabilities']['total'] - $bs['equity']['total']) < 0.05,
            'balanced_consolidated' => abs($bs['assets']['consolidated'] - $bs['liabilities']['consolidated'] - $bs['equity']['consolidated']) < 0.05,
        ];
    }

    /** Intercompany accounts every group company can post to: due from/to group companies, intercompany revenue/cost. */
    public const INTERCOMPANY_ACCOUNTS = [
        ['1350', 'مستحق من شركات المجموعة', 'Due from group companies', 'asset', 'current_asset', 'debit'],
        ['2230', 'مستحق لشركات المجموعة', 'Due to group companies', 'liability', 'current_liability', 'credit'],
        ['4920', 'إيرادات من شركات المجموعة', 'Revenue from group companies', 'revenue', 'other_revenue', 'credit'],
        ['5920', 'تكاليف من شركات المجموعة', 'Costs charged by group companies', 'expense', 'cost_of_sales', 'debit'],
    ];

    public static function ensureIntercompanyAccounts(int $facilityId): void
    {
        foreach (self::INTERCOMPANY_ACCOUNTS as $a) {
            ChartOfAccount::ensure($facilityId, ...$a)->forceFill(['is_intercompany' => true])->save();
        }
    }

    /** Flag (or unflag) accounts by code as intercompany in the chosen companies. */
    public function flagIntercompany(Collection $companies, array $codes): void
    {
        ChartOfAccount::whereIn('facility_id', $companies->pluck('id'))->update(['is_intercompany' => false]);
        if ($codes) {
            ChartOfAccount::whereIn('facility_id', $companies->pluck('id'))->whereIn('account_code', $codes)->update(['is_intercompany' => true]);
        }
    }

    private function add(array &$sections, string $section, ChartOfAccount $a, int $facilityId, float $value): void
    {
        $key = $a->account_code;
        $sections[$section][$key]['code'] ??= $a->account_code;
        $sections[$section][$key]['name'] ??= $a->account_name ?? $a->account_name_ar;
        $sections[$section][$key]['by'][$facilityId] = ($sections[$section][$key]['by'][$facilityId] ?? 0) + $value;
    }
}

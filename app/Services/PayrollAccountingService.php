<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\PayrollRun;
use App\Support\ContractingLedger;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Payroll in the ledger under Saudi rules:
 *  - GOSI (التأمينات الاجتماعية): Saudis — employee annuities + SANED 0.75%, employer annuities + SANED 0.75%
 *    + occupational hazards 2%; non-Saudis — employer 2% occupational hazards only. Annuities are 9% for
 *    legacy employees and rise from 9% to 11% (0.5% each July from 2025) for those first registered on or
 *    after 3 July 2024 — see config/gosi.php; rates follow the payroll period date.
 *    Contribution wage = basic + housing, capped at SAR 45,000 a month.
 *  - End of service (Labor Law Art. 84/85): half a month per year for the first five years, a month per year
 *    after; on resignation 1/3 (2–5 years), 2/3 (5–10 years), full (10+). Accrued monthly as a provision
 *    (IAS 19) at the full (termination) entitlement; the settlement releases it.
 *  - The paid payroll posts by cost centre: Dr salaries + employer GOSI / Cr GOSI payable, employee
 *    advances and bank.
 */
class PayrollAccountingService
{
    public const GOSI_CAP = 45000.0;
    public const GOSI_SAUDI_EMPLOYEE = 0.0975;
    public const GOSI_SAUDI_EMPLOYER = 0.1175;
    public const GOSI_NON_SAUDI_EMPLOYER = 0.02;

    public const ADVANCES = ['1180', 'سلف الموظفين', 'Employee advances', 'asset', 'current_asset', 'debit'];
    public const GOSI_PAYABLE = ['2220', 'التأمينات الاجتماعية المستحقة', 'GOSI contributions payable', 'liability', 'current_liability', 'credit'];
    public const EOS_PROVISION = ['2520', 'مخصص مكافأة نهاية الخدمة', 'End-of-service benefits provision', 'liability', 'long_term_liability', 'credit'];
    public const GOSI_EXPENSE = ['5330', 'حصة المنشأة في التأمينات الاجتماعية', 'Employer GOSI contributions', 'expense', 'operating_expense', 'debit'];
    public const EOS_EXPENSE = ['5320', 'مصروف مكافأة نهاية الخدمة', 'End-of-service benefits expense', 'expense', 'operating_expense', 'debit'];

    public static function ensureAccounts(int $facilityId): void
    {
        foreach ([self::ADVANCES, self::GOSI_PAYABLE, self::EOS_PROVISION, self::GOSI_EXPENSE, self::EOS_EXPENSE] as $a) {
            ChartOfAccount::ensure($facilityId, ...$a);
        }
    }

    /**
     * [employee share, employer share] for one month, at the rates in force on
     * $periodDate (defaults to today). Rates come from config/gosi.php.
     */
    public static function gosi(Employee $e, float $basic, float $housing, $periodDate = null): array
    {
        $wage = min((float) config('gosi.wage_cap', self::GOSI_CAP), max(0, $basic + $housing));
        $rates = self::gosiRates($e, $periodDate);

        return [round($wage * $rates['employee'], 2), round($wage * $rates['employer'], 2)];
    }

    /** True when the employee falls under the 2024 Social Insurance Law (first registered on/after 3 Jul 2024). */
    public static function isNewGosiLaw(Employee $e): bool
    {
        if (in_array($e->gosi_law, ['legacy', 'new'], true)) {
            return $e->gosi_law === 'new';
        }
        $since = $e->gosi_registration_date ?? $e->hire_date;
        if (!$since) {
            return false;
        }

        return Carbon::parse($since)->toDateString() >= config('gosi.new_law_effective_date', '2024-07-03');
    }

    /**
     * Rates for one employee on a date: ['employee' => x, 'employer' => y, 'annuity' => a, 'law' => legacy|new|non_saudi].
     */
    public static function gosiRates(Employee $e, $periodDate = null): array
    {
        $date = Carbon::parse($periodDate ?? now())->toDateString();
        $hazards = self::rateOn((array) config('gosi.occupational_hazards', ['2000-01-01' => self::GOSI_NON_SAUDI_EMPLOYER]), $date);

        if (strtoupper((string) $e->nationality) !== 'SA') {
            return ['employee' => 0.0, 'employer' => $hazards, 'annuity' => 0.0, 'law' => 'non_saudi'];
        }

        $law = self::isNewGosiLaw($e) ? 'new' : 'legacy';
        $annuity = self::rateOn((array) config("gosi.annuity.$law", ['2000-01-01' => 0.09]), $date);
        $saned = self::rateOn((array) config('gosi.saned', ['2000-01-01' => 0.0075]), $date);

        return [
            'employee' => round($annuity + $saned, 6),
            'employer' => round($annuity + $saned + $hazards, 6),
            'annuity' => $annuity,
            'law' => $law,
        ];
    }

    /** The last rate whose effective date is on or before $date (the earliest one if none). */
    private static function rateOn(array $table, string $date): float
    {
        ksort($table);
        $rate = (float) reset($table);
        foreach ($table as $from => $r) {
            if ($from <= $date) {
                $rate = (float) $r;
            }
        }

        return $rate;
    }

    public static function costCenterFor(Employee $e): ?int
    {
        return $e->product_id ? CostCenter::where('facility_id', $e->facility_id)->where('product_id', $e->product_id)->value('id') : null;
    }

    /** Salary expense account: labour cost for a contractor, salaries & wages otherwise. */
    private static function salaryAccount(int $facilityId): string
    {
        return ContractingLedger::isContractor($facilityId) ? ContractingLedger::code($facilityId, 'labour') : '5200';
    }

    /** Advance paid to an employee: Dr employee advances / Cr bank. */
    public function postAdvance(EmployeeAdvance $advance, string $from = '1200'): void
    {
        self::ensureAccounts($advance->facility_id);
        $journal = JournalService::postLines($advance->facility_id, $advance->granted_at ?? today(), __('سلفة موظف') . ' #' . $advance->employee_id, [
            ['account_code' => self::ADVANCES[0], 'debit' => (float) $advance->amount],
            ['account_code' => $from, 'credit' => (float) $advance->amount],
        ], ['reference_type' => 'employee_advance', 'reference_id' => $advance->id]);
        $advance->update(['journal_entry_id' => $journal->id]);
    }

    /**
     * The paid payroll in the ledger, once. Expenses by cost centre (the employee's project).
     * Advances given before this ledger existed are not credited to 1180 (they were never debited).
     */
    public function postPayroll(PayrollRun $run, string $from = '1200')
    {
        if ($run->journal_entry_id || \App\Models\AccountingEntry::where('reference_type', 'payroll')->where('reference_id', $run->id)->exists()) {
            return null;
        }
        $facilityId = (int) $run->facility_id;
        self::ensureAccounts($facilityId);
        $salary = self::salaryAccount($facilityId);
        $run->loadMissing('items.employee');
        $lines = [];
        $add = function (string $code, string $side, float $amount, ?int $cc, string $desc) use (&$lines) {
            if (round($amount, 2) == 0.0) {
                return;
            }
            $k = $code . '|' . $side . '|' . $cc;
            $lines[$k] ??= ['account_code' => $code, 'debit' => 0, 'credit' => 0, 'cost_center_id' => $cc, 'description' => $desc];
            $lines[$k][$side] = round($lines[$k][$side] + $amount, 2);
        };
        $label = __('رواتب') . ' ' . $run->period;
        foreach ($run->items as $item) {
            $e = $item->employee;
            $cc = $item->cost_center_id ?? ($e ? self::costCenterFor($e) : null);
            $gross = (float) $item->basic_salary + (float) $item->allowances + (float) $item->overtime - (float) $item->absence_deduction;
            $advance = (float) $item->advance_deduction;
            $bookedAdvance = $advance > 0 && $e && EmployeeAdvance::where('employee_id', $e->id)->whereNotNull('journal_entry_id')->exists();
            $other = round((float) $item->other_deductions - (float) $item->gosi_employee - $advance, 2);   // fines etc. (reduce the expense)
            $add($salary, 'debit', $gross - max(0, $other), $cc, $label);
            $add(self::GOSI_EXPENSE[0], 'debit', (float) $item->gosi_employer, $cc, __('حصة المنشأة في التأمينات') . ' ' . $run->period);
            $add(self::GOSI_PAYABLE[0], 'credit', (float) $item->gosi_employee + (float) $item->gosi_employer, null, __('التأمينات الاجتماعية') . ' ' . $run->period);
            if ($bookedAdvance) {
                $add(self::ADVANCES[0], 'credit', $advance, null, __('استقطاع سلف') . ' ' . $run->period);
            } elseif ($advance > 0) {
                // advance never booked as a receivable: the deduction lowers the cost actually paid
                $add($salary, 'debit', -$advance, $cc, $label);
            }
            $add($from, 'credit', (float) $item->net_salary, null, __('صرف رواتب') . ' ' . $run->period);
        }
        $lines = array_values(array_filter($lines, fn ($l) => $l['debit'] > 0.004 || $l['credit'] > 0.004));
        if (!$lines) {
            return null;
        }
        // Rounding of shares never blocks the payroll: settle cents on the salary line
        $d = array_sum(array_column($lines, 'debit'));
        $c = array_sum(array_column($lines, 'credit'));
        if (abs($d - $c) >= 0.005 && abs($d - $c) < 1) {
            $lines[0][$d > $c ? 'debit' : 'credit'] = round($lines[0][$d > $c ? 'debit' : 'credit'] - abs($d - $c), 2);
        }
        // Booked on the day it is paid (the payroll month may already be closed)
        $date = today();
        $journal = JournalService::postLines($facilityId, $date, $label, $lines, ['reference_type' => 'payroll', 'reference_id' => $run->id]);
        $run->update(['journal_entry_id' => $journal->id]);

        return $journal;
    }

    // ================================================================= end of service

    /** Provision held for one employee: accruals less settlements. */
    public function provisionBalance(Employee $e): float
    {
        return round((float) DB::table('eos_accruals')->where('employee_id', $e->id)->sum('amount')
            - (float) DB::table('eos_settlements')->where('employee_id', $e->id)->sum('provision_used'), 2);
    }

    /** Monthly accrual: bring each employee's provision to the full entitlement at month end. */
    public function accrueEndOfService(int $facilityId, string $period)
    {
        self::ensureAccounts($facilityId);
        $monthEnd = Carbon::createFromFormat('Y-m-d', $period . '-01')->endOfMonth();
        $employees = Employee::where('facility_id', $facilityId)->whereNotNull('hire_date')->whereDate('hire_date', '<=', $monthEnd)
            ->where(fn ($q) => $q->where('status', '!=', 'terminated')->orWhereDate('termination_date', '>', $monthEnd))
            ->get();

        return JournalService::batch(function () use ($facilityId, $period, $monthEnd, $employees) {
            $lines = [];
            $rows = [];
            foreach ($employees as $e) {
                if (DB::table('eos_accruals')->where('employee_id', $e->id)->where('period', $period)->exists()) {
                    continue;
                }
                $eos = $e->endOfService($monthEnd->copy(), 'termination');
                $charge = round($eos['amount'] - $this->provisionBalance($e), 2);
                if (abs($charge) < 0.01) {
                    continue;
                }
                $cc = self::costCenterFor($e);
                $k = $cc ?? 0;
                $lines['e' . $k] ??= ['account_code' => self::EOS_EXPENSE[0], 'debit' => 0, 'credit' => 0, 'cost_center_id' => $cc];
                $lines['e' . $k][$charge > 0 ? 'debit' : 'credit'] += abs($charge);
                $lines['p'] ??= ['account_code' => self::EOS_PROVISION[0], 'debit' => 0, 'credit' => 0];
                $lines['p'][$charge > 0 ? 'credit' : 'debit'] += abs($charge);
                $rows[] = [$e, $eos, $charge];
            }
            if (!$rows) {
                return null;
            }
            // Net each line to one side
            $lines = array_values(array_map(function ($l) {
                $net = round($l['debit'] - $l['credit'], 2);

                return ['account_code' => $l['account_code'], 'debit' => max(0, $net), 'credit' => max(0, -$net), 'cost_center_id' => $l['cost_center_id'] ?? null];
            }, $lines));
            $date = $monthEnd->gt(today()) ? today() : $monthEnd;
            $journal = JournalService::postLines($facilityId, $date, __('استحقاق مكافأة نهاية الخدمة لشهر') . ' ' . $period, $lines, ['reference_type' => 'eos_accrual', 'reference_id' => (int) str_replace('-', '', $period)]);
            foreach ($rows as [$e, $eos, $charge]) {
                DB::table('eos_accruals')->insert([
                    'facility_id' => $facilityId, 'employee_id' => $e->id, 'period' => $period, 'years_of_service' => $eos['years'],
                    'required' => $eos['amount'], 'amount' => $charge, 'journal_entry_id' => $journal->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $journal;
        });
    }

    /**
     * Final settlement on leaving: pay the entitlement for the reason (termination / resignation /
     * contract_end / force_majeure), release the provision, the difference to expense.
     */
    public function settleEndOfService(Employee $e, string $date, string $reason, string $from = '1200'): array
    {
        self::ensureAccounts($e->facility_id);
        $when = Carbon::parse($date);
        $eos = $e->endOfService($when->copy(), $reason === 'resignation' ? 'resignation' : 'termination');
        $provision = max(0, $this->provisionBalance($e));
        $amount = (float) $eos['amount'];

        return JournalService::batch(function () use ($e, $when, $reason, $eos, $provision, $amount, $from) {
            $lines = [];
            if ($provision > 0) {
                $lines[] = ['account_code' => self::EOS_PROVISION[0], 'debit' => $provision];
            }
            if ($amount > 0) {
                $lines[] = ['account_code' => $from, 'credit' => $amount];
            }
            $diff = round($amount - $provision, 2);
            if (abs($diff) >= 0.01) {
                $lines[] = ['account_code' => self::EOS_EXPENSE[0], 'debit' => max(0, $diff), 'credit' => max(0, -$diff), 'cost_center_id' => self::costCenterFor($e)];
            }
            $journal = count($lines) >= 2
                ? JournalService::postLines($e->facility_id, $when, __('تسوية مكافأة نهاية الخدمة') . ' — ' . ($e->name ?? '#' . $e->id), $lines, ['reference_type' => 'eos_settlement', 'reference_id' => $e->id])
                : null;
            DB::table('eos_settlements')->insert([
                'facility_id' => $e->facility_id, 'employee_id' => $e->id, 'settlement_date' => $when->toDateString(), 'reason' => $reason,
                'years_of_service' => $eos['years'], 'entitlement' => $amount, 'provision_used' => $provision,
                'journal_entry_id' => $journal?->id, 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $e->forceFill(['status' => 'terminated', 'termination_date' => $when->toDateString()])->save();

            return ['entitlement' => $amount, 'provision_used' => $provision, 'difference' => $diff, 'years' => $eos['years'], 'journal' => $journal];
        });
    }
}

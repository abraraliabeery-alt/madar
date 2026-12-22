<?php

namespace App\Support;

use App\Models\ChartOfAccount;
use App\Models\Facility;

/**
 * Ledger accounts a contracting company needs on top of the generic chart:
 * contract revenue and the four cost families (materials, labour,
 * subcontractors, equipment) plus overheads. Created on first use, so older
 * companies get them too. Non-contracting companies keep the generic 4100/5100.
 */
class ContractingLedger
{
    public const ACCOUNTS = [
        'revenue' => ['4300', 'إيرادات عقود المقاولات', 'Contract revenue', 'revenue', 'operating_revenue', 'credit', '4100'],
        'materials' => ['5200', 'تكلفة المواد', 'Materials cost', 'expense', 'cost_of_sales', 'debit', '5100'],
        'labour' => ['5300', 'تكلفة العمالة', 'Labour cost', 'expense', 'cost_of_sales', 'debit', '5100'],
        'subcontract' => ['5400', 'تكلفة مقاولي الباطن', 'Subcontractors cost', 'expense', 'cost_of_sales', 'debit', '5100'],
        'equipment' => ['5500', 'تكلفة المعدات', 'Equipment cost', 'expense', 'cost_of_sales', 'debit', '5100'],
        'other_direct' => ['5800', 'تكاليف مباشرة أخرى للمشاريع', 'Other direct project costs', 'expense', 'cost_of_sales', 'debit', '5100'],
        'overheads' => ['5600', 'مصروفات عمومية وإدارية', 'General & administrative expenses', 'expense', 'administrative_expense', 'debit', '5100'],
    ];

    private static array $isContractor = [];

    public static function isContractor(int $facilityId): bool
    {
        // A hybrid company (developer + contractor, platform mode "lifecycle") does contracting work
        // too, so it books on the contracting accounts and project cost centres like a contractor.
        return self::$isContractor[$facilityId] ??= (function () use ($facilityId) {
            $facility = Facility::find($facilityId);

            return (bool) $facility?->isContractor() || $facility?->facilityCategory?->platform_mode === 'lifecycle';
        })();
    }

    /** Account code to post to for this purpose (ensures it exists for contractors). */
    public static function code(int $facilityId, string $purpose): string
    {
        [$code, $ar, $en, $type, $category, $normal, $fallback] = self::ACCOUNTS[$purpose];
        if (!self::isContractor($facilityId)) {
            return $fallback;
        }
        ChartOfAccount::ensure($facilityId, $code, $ar, $en, $type, $category, $normal);

        return $code;
    }

    public static function accountId(int $facilityId, string $purpose): ?int
    {
        $code = self::code($facilityId, $purpose);

        return ChartOfAccount::forCode((int) ($facilityId), $code)?->id;
    }

    /** Advance payments received from clients: a liability until recovered from the certificates. */
    public static function advanceAccount(int $facilityId): string
    {
        ChartOfAccount::ensure($facilityId, '2130', 'دفعات مقدمة من العملاء', 'Advance payments from clients', 'liability', 'current_liability', 'credit');

        return '2130';
    }

    /** Give a contracting company the whole set up front (used when the company is created). */
    public static function ensureAll(int $facilityId): void
    {
        if (self::isContractor($facilityId)) {
            foreach (array_keys(self::ACCOUNTS) as $purpose) {
                self::code($facilityId, $purpose);
            }
        }
    }
}

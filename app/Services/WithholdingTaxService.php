<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\ForeignPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Payments to non-residents and imports.
 *
 *  - Withholding tax (Income Tax Law Art. 68): deducted from the payment at the company's rate for the payment
 *    type (config/withholding_tax.php, overridable per company). Dr expense (gross) / Cr bank (net) /
 *    Cr WHT payable. Declared and paid to ZATCA within 10 days after the month.
 *  - VAT on imported services — reverse charge (VAT return box 9): the company self-assesses output VAT and
 *    recovers the same input VAT: Dr input VAT / Cr output VAT.
 *  - VAT on imported goods paid at customs (box 8): Dr input VAT / Cr the account it was paid from.
 */
class WithholdingTaxService
{
    public const PAYABLE = ['2260', 'ضريبة الاستقطاع المستحقة', 'Withholding tax payable', 'liability', 'current_liability', 'credit'];
    public const VAT_INPUT = ['1140', 'ضريبة مدخلات مستردة', 'Input VAT recoverable', 'asset', 'current_asset', 'debit'];
    public const VAT_OUTPUT = ['2110', 'ضريبة القيمة المضافة المستحقة', 'Output VAT payable', 'liability', 'current_liability', 'credit'];

    public static function types(): array
    {
        return (array) config('withholding_tax.types', []);
    }

    public static function labels(): array
    {
        return collect(self::types())->map(fn ($t) => __($t['ar']))->all();
    }

    /** The company's rate for a payment type (its own override, else the default). */
    public static function rate(int $facilityId, string $type): float
    {
        $own = DB::table('withholding_tax_rates')->where('facility_id', $facilityId)->where('payment_type', $type)->value('rate');

        return $own !== null ? (float) $own : (float) (self::types()[$type]['rate'] ?? 0);
    }

    public static function rates(int $facilityId): array
    {
        return collect(self::types())->keys()->mapWithKeys(fn ($t) => [$t => self::rate($facilityId, $t)])->all();
    }

    public static function setRate(int $facilityId, string $type, ?float $rate): void
    {
        abort_unless(isset(self::types()[$type]), 422);
        if ($rate === null || abs($rate - (float) self::types()[$type]['rate']) < 0.00001) {
            DB::table('withholding_tax_rates')->where('facility_id', $facilityId)->where('payment_type', $type)->delete();

            return;
        }
        DB::table('withholding_tax_rates')->updateOrInsert(['facility_id' => $facilityId, 'payment_type' => $type], ['rate' => $rate, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * Record and post a payment. $data: payment_date, payee_name, payee_country?, reference?, payment_type, gross_amount,
     * expense_account_id, paid_from_account_id, vat_treatment (none|reverse_charge|import_customs), vat_base?, cost_center_id?, notes?
     */
    public function record(int $facilityId, array $data): ForeignPayment
    {
        $type = $data['payment_type'];
        if (!isset(self::types()[$type])) {
            throw new \DomainException(__('نوع الدفعة غير معروف'));
        }
        $gross = round((float) $data['gross_amount'], 2);
        if ($gross <= 0) {
            throw new \DomainException(__('المبلغ يجب أن يكون أكبر من صفر'));
        }
        $rate = self::rate($facilityId, $type);
        $wht = round($gross * $rate, 2);
        $treatment = $data['vat_treatment'] ?? 'none';
        $vatBase = $treatment === 'none' ? 0.0 : round((float) ($data['vat_base'] ?? $gross), 2);
        $vatRate = TaxService::standardRate($facilityId, $data['payment_date']) / 100;
        $vat = round($vatBase * $vatRate, 2);

        $expense = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($data['expense_account_id']);
        $from = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($data['paid_from_account_id']);

        return JournalService::batch(function () use ($facilityId, $data, $type, $gross, $rate, $wht, $treatment, $vatBase, $vat, $expense, $from) {
            $p = ForeignPayment::create([
                'facility_id' => $facilityId, 'payment_date' => Carbon::parse($data['payment_date'])->toDateString(),
                'payee_name' => $data['payee_name'], 'payee_country' => isset($data['payee_country']) ? strtoupper($data['payee_country']) : null,
                'reference' => $data['reference'] ?? null, 'payment_type' => $type, 'gross_amount' => $gross, 'wht_rate' => $rate,
                'wht_amount' => $wht, 'net_paid' => round($gross - $wht, 2), 'vat_treatment' => $treatment, 'vat_base' => $vatBase,
                'vat_amount' => $vat, 'expense_account_id' => $expense->id, 'paid_from_account_id' => $from->id,
                'cost_center_id' => $data['cost_center_id'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => Auth::id(),
            ]);

            $label = __('دفعة لغير مقيم') . ' — ' . $p->payee_name . ($p->reference ? ' (' . $p->reference . ')' : '');
            $lines = [
                ['account' => $expense, 'debit' => $gross, 'cost_center_id' => $p->cost_center_id, 'description' => $label],
                ['account' => $from, 'credit' => round($gross - $wht, 2), 'description' => $label],
            ];
            if ($wht > 0) {
                $lines[] = ['account' => ChartOfAccount::ensure($facilityId, ...self::PAYABLE), 'credit' => $wht, 'description' => __('ضريبة استقطاع') . ' ' . ($rate * 100) . '% — ' . $p->payee_name];
            }
            if ($vat > 0) {
                $input = ChartOfAccount::ensure($facilityId, ...self::VAT_INPUT);
                $lines[] = ['account' => $input, 'debit' => $vat, 'description' => __('ضريبة مدخلات على الاستيراد') . ' — ' . $p->payee_name];
                $lines[] = $treatment === 'reverse_charge'
                    ? ['account' => ChartOfAccount::ensure($facilityId, ...self::VAT_OUTPUT), 'credit' => $vat, 'description' => __('ضريبة مخرجات — احتساب عكسي') . ' — ' . $p->payee_name]
                    : ['account' => $from, 'credit' => $vat, 'description' => __('ضريبة قيمة مضافة مدفوعة للجمارك') . ' — ' . $p->payee_name];
            }
            $journal = JournalService::postLines($facilityId, $p->payment_date, $label, $lines, ['reference_type' => 'foreign_payment', 'reference_id' => $p->id]);
            $p->update(['journal_entry_id' => $journal->id]);

            return $p->fresh();
        });
    }

    public function reverse(ForeignPayment $p, ?string $reason = null): ForeignPayment
    {
        if ($p->status !== 'posted') {
            throw new \DomainException(__('الدفعة معكوسة من قبل'));
        }
        if ($p->wht_settlement_journal_id) {
            throw new \DomainException(__('ضريبة الاستقطاع على هذه الدفعة سددت للهيئة — لا تعكس'));
        }

        return DB::transaction(function () use ($p, $reason) {
            if ($p->journal && $p->journal->status === 'posted') {
                JournalService::reverse($p->journal, $reason ?: __('عكس دفعة لغير مقيم'));
            }
            $p->update(['status' => 'reversed']);

            return $p->fresh();
        });
    }

    /** Payments posted in a month (Y-m). */
    public function forMonth(int $facilityId, string $month): Collection
    {
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();

        return ForeignPayment::where('facility_id', $facilityId)->where('status', 'posted')
            ->whereBetween('payment_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->orderBy('payment_date')->get();
    }

    /** Monthly withholding tax return: by payment type, with the due date. */
    public function monthlyReturn(int $facilityId, string $month): array
    {
        $rows = $this->forMonth($facilityId, $month)->filter(fn ($p) => (float) $p->wht_amount > 0);
        $labels = self::labels();
        $byType = $rows->groupBy('payment_type')->map(fn ($g, $type) => [
            'type' => $type, 'label' => $labels[$type] ?? $type, 'rate' => (float) $g->first()->wht_rate,
            'count' => $g->count(), 'gross' => round($g->sum('gross_amount'), 2), 'wht' => round($g->sum('wht_amount'), 2),
        ])->values();
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01');

        return [
            'month' => $month,
            'due_date' => $start->copy()->addMonth()->day(10)->toDateString(),
            'payments' => $rows->values(),
            'by_type' => $byType,
            'total_gross' => round($rows->sum('gross_amount'), 2),
            'total_wht' => round($rows->sum('wht_amount'), 2),
            'unsettled' => round($rows->whereNull('wht_settlement_journal_id')->sum('wht_amount'), 2),
        ];
    }

    /** Pay the month's withholding tax to ZATCA: Dr WHT payable / Cr bank. */
    public function settle(int $facilityId, string $month, int $fromAccountId, $date): ?\App\Models\JournalEntry
    {
        $rows = $this->forMonth($facilityId, $month)->filter(fn ($p) => (float) $p->wht_amount > 0 && !$p->wht_settlement_journal_id);
        $total = round($rows->sum('wht_amount'), 2);
        if ($total <= 0) {
            throw new \DomainException(__('لا توجد ضريبة استقطاع غير مسددة لهذا الشهر'));
        }
        $from = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($fromAccountId);

        return DB::transaction(function () use ($facilityId, $month, $rows, $total, $from, $date) {
            $label = __('سداد ضريبة الاستقطاع لشهر') . ' ' . $month;
            $journal = JournalService::postLines($facilityId, $date, $label, [
                ['account' => ChartOfAccount::ensure($facilityId, ...self::PAYABLE), 'debit' => $total],
                ['account' => $from, 'credit' => $total],
            ], ['reference_type' => 'wht_settlement', 'reference_id' => (int) str_replace('-', '', $month)]);
            ForeignPayment::whereIn('id', $rows->pluck('id'))->update(['wht_settlement_journal_id' => $journal->id]);

            return $journal;
        });
    }

    /** VAT return boxes 8 (imports, VAT paid at customs) and 9 (reverse charge) for a period. */
    public static function vatBoxes(int $facilityId, $from, $to): array
    {
        $rows = ForeignPayment::where('facility_id', $facilityId)->where('status', 'posted')
            ->whereBetween('payment_date', [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()])
            ->whereIn('vat_treatment', ['reverse_charge', 'import_customs'])->get(['vat_treatment', 'vat_base', 'vat_amount']);
        $box = fn ($t) => ['amount' => round($rows->where('vat_treatment', $t)->sum('vat_base'), 2), 'adjustment' => 0.0, 'vat' => round($rows->where('vat_treatment', $t)->sum('vat_amount'), 2)];

        return [8 => $box('import_customs'), 9 => $box('reverse_charge')];
    }
}

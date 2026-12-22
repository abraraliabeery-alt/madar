<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\BankGuarantee;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Bank guarantees of a contracting company (خطابات الضمان).
 *
 * A guarantee itself is off the balance sheet (a contingent commitment of the bank). What
 * the books see is the money around it:
 *  - cash margin the bank blocks (غطاء نقدي): Dr 1150 guarantee margins / Cr 1200 bank — and back on release;
 *  - the bank's commission: Dr 5650 guarantee commissions / Cr 1200 bank;
 *  - a claim (تسييل): the margin is lost and the bank's payment beyond it is owed to the bank:
 *    Dr 5660 loss on claimed guarantees / Cr 1150 margin / Cr 2160 due to bank.
 */
class BankGuaranteeService
{
    public const MARGIN = '1150';
    public const BANK = '1200';
    public const COMMISSION = '5650';
    public const CLAIM_LOSS = '5660';
    public const DUE_TO_BANK = '2160';

    public function create(int $facilityId, array $data): BankGuarantee
    {
        return \App\Services\JournalService::batch(function () use ($facilityId, $data) {
            $g = BankGuarantee::create([
                'facility_id' => $facilityId,
                'type' => $data['type'],
                'product_id' => $data['product_id'] ?? null,
                'contract_id' => $data['contract_id'] ?? null,
                'tender_reference' => $data['tender_reference'] ?? null,
                'guarantee_number' => $data['guarantee_number'] ?? null,
                'amount' => $data['amount'],
                'rate' => $data['rate'] ?? null,
                'base_amount' => $data['base_amount'] ?? null,
                'issue_date' => $data['issue_date'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'status' => 'active',
                'cash_margin' => $data['cash_margin'] ?? 0,
                'commission' => $data['commission'] ?? 0,
                'created_by' => Auth::id(),
            ]);
            $g->translations()->create([
                'locale' => app()->getLocale(),
                'bank_name' => $data['bank_name'],
                'beneficiary' => $data['beneficiary'] ?? null,
                'subject' => $data['subject'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $label = $this->label($g);
            if ((float) $g->cash_margin > 0) {
                $this->ensureAccounts($facilityId);
                AccountingEntry::postToAccount(self::MARGIN, 'debit', $g->cash_margin, __('غطاء نقدي لخطاب ضمان') . " — {$label}", $facilityId, 'bank_guarantee', $g->id, $g->contract_id);
                AccountingEntry::postToAccount(self::BANK, 'credit', $g->cash_margin, __('حجز غطاء خطاب ضمان') . " — {$label}", $facilityId, 'bank_guarantee', $g->id, $g->contract_id);
            }
            if ((float) $g->commission > 0) {
                $this->ensureAccounts($facilityId);
                AccountingEntry::postToAccount(self::COMMISSION, 'debit', $g->commission, __('عمولة إصدار خطاب ضمان') . " — {$label}", $facilityId, 'bank_guarantee', $g->id, $g->contract_id);
                AccountingEntry::postToAccount(self::BANK, 'credit', $g->commission, __('عمولة بنكية') . " — {$label}", $facilityId, 'bank_guarantee', $g->id, $g->contract_id);
            }

            return $g;
        });
    }

    /** Extend the validity (تمديد) — with any extra bank commission it cost. */
    public function extend(BankGuarantee $g, string $newExpiry, float $commission = 0, ?string $note = null): BankGuarantee
    {
        abort_unless($g->status === 'active', 422, __('لا يمكن تمديد ضمان غير ساري'));
        abort_if($g->expiry_date && $newExpiry <= $g->expiry_date->toDateString(), 422, __('تاريخ الانتهاء الجديد لازم يكون بعد الحالي'));

        return \App\Services\JournalService::batch(function () use ($g, $newExpiry, $commission, $note) {
            $g->addHistory('extend', ['from' => $g->expiry_date?->toDateString(), 'to' => $newExpiry, 'commission' => $commission, 'note' => $note]);
            $g->expiry_date = $newExpiry;
            $g->commission = (float) $g->commission + $commission;
            $g->save();
            if ($commission > 0) {
                $this->ensureAccounts($g->facility_id);
                $label = $this->label($g);
                AccountingEntry::postToAccount(self::COMMISSION, 'debit', $commission, __('عمولة تمديد خطاب ضمان') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
                AccountingEntry::postToAccount(self::BANK, 'credit', $commission, __('عمولة بنكية') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            }

            return $g;
        });
    }

    /** Reduce the amount (تخفيض) — e.g. an advance-payment guarantee as the advance is recovered. */
    public function reduce(BankGuarantee $g, float $newAmount, ?string $note = null): BankGuarantee
    {
        abort_unless($g->status === 'active', 422, __('لا يمكن تخفيض ضمان غير ساري'));
        abort_unless($newAmount > 0 && $newAmount < (float) $g->amount, 422, __('القيمة الجديدة لازم تكون أقل من الحالية وأكبر من صفر'));
        $g->addHistory('reduce', ['from' => (float) $g->amount, 'to' => $newAmount, 'note' => $note]);
        $g->amount = $newAmount;
        $g->save();

        return $g;
    }

    /** Release (إفراج): the original is returned to the bank; any cash margin comes back to the account. */
    public function release(BankGuarantee $g, ?string $note = null): BankGuarantee
    {
        abort_unless($g->status === 'active', 422, __('الضمان مفرج عنه أو مسيل من قبل'));

        return \App\Services\JournalService::batch(function () use ($g, $note) {
            if ((float) $g->cash_margin > 0) {
                $this->ensureAccounts($g->facility_id);
                $label = $this->label($g);
                AccountingEntry::postToAccount(self::BANK, 'debit', $g->cash_margin, __('استرداد غطاء خطاب ضمان') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
                AccountingEntry::postToAccount(self::MARGIN, 'credit', $g->cash_margin, __('إفراج خطاب ضمان') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            }
            $g->addHistory('release', ['note' => $note]);
            $g->status = 'released';
            $g->released_at = now();
            $g->save();

            return $g;
        });
    }

    /** Claim (تسييل) by the beneficiary: the full amount is paid out by the bank. */
    public function claim(BankGuarantee $g, ?string $note = null): BankGuarantee
    {
        abort_unless($g->status === 'active', 422, __('الضمان مفرج عنه أو مسيل من قبل'));

        return \App\Services\JournalService::batch(function () use ($g, $note) {
            $this->ensureAccounts($g->facility_id);
            $label = $this->label($g);
            $amount = (float) $g->amount;
            $margin = min((float) $g->cash_margin, $amount);
            AccountingEntry::postToAccount(self::CLAIM_LOSS, 'debit', $amount, __('تسييل خطاب ضمان') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            if ($margin > 0) {
                AccountingEntry::postToAccount(self::MARGIN, 'credit', $margin, __('خصم الغطاء النقدي عند التسييل') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            }
            if ($amount - $margin > 0) {
                AccountingEntry::postToAccount(self::DUE_TO_BANK, 'credit', round($amount - $margin, 2), __('مستحق للبنك عن ضمان مسيل') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            }
            // A margin larger than the claim comes back to the account
            if ((float) $g->cash_margin > $margin) {
                $back = round((float) $g->cash_margin - $margin, 2);
                AccountingEntry::postToAccount(self::BANK, 'debit', $back, __('استرداد باقي الغطاء النقدي') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
                AccountingEntry::postToAccount(self::MARGIN, 'credit', $back, __('استرداد باقي الغطاء النقدي') . " — {$label}", $g->facility_id, 'bank_guarantee', $g->id, $g->contract_id);
            }
            $g->addHistory('claim', ['note' => $note]);
            $g->status = 'claimed';
            $g->claimed_at = now();
            $g->save();

            return $g;
        });
    }

    /** Suggested base and amount for a new guarantee on a contract (editable on the form). */
    public function suggestion(string $type, ?Contract $contract): array
    {
        if (!$contract) {
            return ['base' => null, 'rate' => BankGuarantee::DEFAULT_RATES[$type] ?? null, 'amount' => null];
        }
        if ($type === 'advance_payment') {
            $base = app(ContractingService::class)->advanceAgreed($contract);
        } elseif ($type === 'retention') {
            $base = $contract->product_id ? app(ContractingService::class)->retentionHeld($contract->product_id, 'client') : 0;
        } else {
            $base = (float) $contract->total_amount;
        }
        $rate = BankGuarantee::DEFAULT_RATES[$type] ?? null;

        return ['base' => $base, 'rate' => $rate, 'amount' => $rate ? round($base * $rate / 100, 2) : null];
    }

    /** Summary figures for a facility's register and dashboard. */
    public function summary(int $facilityId, int $soonDays = 30): array
    {
        $active = BankGuarantee::where('facility_id', $facilityId)->where('status', 'active');

        return [
            'active_count' => (clone $active)->count(),
            'active_amount' => round((float) (clone $active)->sum('amount'), 2),
            'margin_held' => round((float) (clone $active)->sum('cash_margin'), 2),
            'expiring' => (clone $active)->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', today())
                ->whereDate('expiry_date', '<=', today()->addDays($soonDays))->count(),
            'expired' => (clone $active)->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today())->count(),
            'by_type' => (clone $active)->selectRaw('type, COUNT(*) as n, SUM(amount) as total')->groupBy('type')->get()->keyBy('type'),
        ];
    }

    public function label(BankGuarantee $g): string
    {
        return (BankGuarantee::typeLabels()[$g->type] ?? $g->type) . ($g->guarantee_number ? ' ' . $g->guarantee_number : ' #' . $g->id);
    }

    private function ensureAccounts(int $facilityId): void
    {
        ChartOfAccount::ensure($facilityId, self::MARGIN, 'هوامش خطابات الضمان', 'Letters of guarantee margins', 'asset', 'current_asset', 'debit');
        ChartOfAccount::ensure($facilityId, self::BANK, 'البنوك', 'Banks', 'asset', 'current_asset', 'debit');
        ChartOfAccount::ensure($facilityId, self::COMMISSION, 'عمولات خطابات الضمان', 'Letter of guarantee commissions', 'expense', 'administrative_expense', 'debit');
        ChartOfAccount::ensure($facilityId, self::CLAIM_LOSS, 'خسائر تسييل خطابات الضمان', 'Loss on claimed guarantees', 'expense', 'administrative_expense', 'debit');
        ChartOfAccount::ensure($facilityId, self::DUE_TO_BANK, 'مستحق للبنك عن ضمانات مسيلة', 'Due to bank for claimed guarantees', 'liability', 'current_liability', 'credit');
    }
}

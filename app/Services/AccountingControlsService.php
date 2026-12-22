<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\BankReconciliation;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\VatReturn;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Bank reconciliation, receipt/payment vouchers and the VAT return.
 * Everything posts through AccountingEntry, so closed periods stay protected.
 */
class AccountingControlsService
{
    // ================================================================= accounts

    /** Cash & bank accounts a facility can reconcile / pay from. */
    public function cashAccounts(int $facilityId): Collection
    {
        // The company's own list (ربط الحسابات) replaces the code pattern once it is set
        $chosen = \App\Support\PostingAccounts::cashAccountIds($facilityId);
        if ($chosen !== null) {
            return ChartOfAccount::where('facility_id', $facilityId)->whereIn('id', $chosen)
                ->where('is_active', true)->orderBy('account_code')->get();
        }

        return ChartOfAccount::where('facility_id', $facilityId)
            ->where('account_type', 'asset')
            ->where(fn ($q) => $q->whereIn('account_code', ['1100', '1200'])
                ->orWhere('account_code', 'like', '11_0')->orWhere('account_code', 'like', '12_0'))
            ->where('account_code', '!=', '1140')
            ->where('is_active', true)
            ->orderBy('account_code')->get();
    }

    private function signed(AccountingEntry $e, ChartOfAccount $account): float
    {
        $debitNormal = ($account->normal_balance ?? 'debit') !== 'credit';
        $v = (float) $e->amount;

        return ($e->entry_type === 'debit') === $debitNormal ? $v : -$v;
    }

    private function sumSigned(Collection $entries, ChartOfAccount $account): float
    {
        return round($entries->sum(fn ($e) => $this->signed($e, $account)), 2);
    }

    public function bookBalance(ChartOfAccount $account, $date): float
    {
        $entries = AccountingEntry::where('account_id', $account->id)->whereDate('entry_date', '<=', Carbon::parse($date))->get(['entry_type', 'amount']);

        return round((float) $account->opening_balance + $this->sumSigned($entries, $account), 2);
    }

    /** Balance of everything already matched to a bank statement. */
    public function reconciledBalance(ChartOfAccount $account): float
    {
        $entries = AccountingEntry::where('account_id', $account->id)->whereNotNull('reconciled_at')->get(['entry_type', 'amount']);

        return round((float) $account->opening_balance + $this->sumSigned($entries, $account), 2);
    }

    // ================================================================= bank reconciliation

    public function startReconciliation(ChartOfAccount $account, string $date, float $statementBalance): BankReconciliation
    {
        $open = BankReconciliation::where('account_id', $account->id)->where('status', 'draft')->first();
        if ($open) {
            $open->update(['statement_date' => $date, 'statement_balance' => $statementBalance]);

            return $this->refreshReconciliation($open);
        }

        return $this->refreshReconciliation(BankReconciliation::create([
            'facility_id' => $account->facility_id,
            'account_id' => $account->id,
            'statement_date' => $date,
            'statement_balance' => $statementBalance,
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]));
    }

    public function refreshReconciliation(BankReconciliation $rec, array $tickedIds = []): BankReconciliation
    {
        $account = $rec->account;
        $ticked = AccountingEntry::whereIn('id', $tickedIds)->where('account_id', $account->id)->whereNull('reconciled_at')->get(['entry_type', 'amount']);
        $rec->update([
            'book_balance' => $this->bookBalance($account, $rec->statement_date),
            'cleared_balance' => round($this->reconciledBalance($account) + $this->sumSigned($ticked, $account), 2),
        ]);

        return $rec;
    }

    /** Entries on the account up to the statement date that no statement has matched yet. */
    public function unreconciled(BankReconciliation $rec): Collection
    {
        return AccountingEntry::where('account_id', $rec->account_id)
            ->whereNull('reconciled_at')
            ->whereDate('entry_date', '<=', $rec->statement_date)
            ->orderBy('entry_date')->orderBy('id')->get()
            ->each(fn ($e) => $e->signed_amount = $this->signed($e, $rec->account));
    }

    public function completeReconciliation(BankReconciliation $rec, array $entryIds): BankReconciliation
    {
        return \App\Services\JournalService::batch(function () use ($rec, $entryIds) {
            $rec = BankReconciliation::whereKey($rec->id)->lockForUpdate()->firstOrFail();
            abort_if($rec->status !== 'draft', 422, __('التسوية مكتملة من قبل'));
            $this->refreshReconciliation($rec, $entryIds);
            if (abs($rec->difference) >= 0.01) {
                throw new \DomainException(__('رصيد البنود المحددة لا يساوي رصيد كشف البنك. الفرق') . ': ' . number_format($rec->difference, 2));
            }
            AccountingEntry::whereIn('id', $entryIds)->where('account_id', $rec->account_id)->whereNull('reconciled_at')
                ->update(['reconciled_at' => now(), 'bank_reconciliation_id' => $rec->id]);
            $rec->update(['status' => 'completed', 'completed_at' => now()]);

            return $rec;
        });
    }

    /** Bank charges (expense) or bank interest (revenue) seen on the statement but not in the books. */
    public function postBankAdjustment(BankReconciliation $rec, string $type, float $amount, string $description): void
    {
        $facilityId = $rec->facility_id;
        $counterCode = $type === 'interest' ? '4100' : \App\Support\ContractingLedger::code($facilityId, 'overheads');
        $counter = ChartOfAccount::forCodeOrFail((int) ($facilityId), $counterCode);
        $date = $rec->statement_date->toDateString();
        \App\Services\JournalService::batch(function () use ($rec, $type, $amount, $description, $counter, $facilityId, $date) {
            foreach ([[$rec->account, $type === 'interest' ? 'debit' : 'credit'], [$counter, $type === 'interest' ? 'credit' : 'debit']] as [$acc, $side]) {
                AccountingEntry::create([
                    'entry_type' => $side,
                    'account_id' => $acc->id,
                    'account_type' => $acc->account_type,
                    'amount' => $amount,
                    'description' => $description,
                    'reference_type' => 'bank_reconciliation',
                    'reference_id' => $rec->id,
                    'facility_id' => $facilityId,
                    'entry_date' => $date,
                ]);
            }
        });
    }

    // ================================================================= vouchers

    /** Next gap-free number, taken under a lock on the facility row. */
    private function nextVoucherNumber(int $facilityId, string $kind, int $year): array
    {
        Facility::whereKey($facilityId)->lockForUpdate()->first();
        $seq = (int) Voucher::where('facility_id', $facilityId)->where('kind', $kind)->where('year', $year)->max('seq') + 1;

        return [$seq, ($kind === 'receipt' ? 'RV' : 'PV') . '-' . $year . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT)];
    }

    /** Only approved subcontractor bills visible to the current member. */
    public function openCertificateBills(int $facilityId)
    {
        $certificates = \App\Models\PaymentCertificate::where('facility_id', $facilityId)
            ->where('party', 'subcontractor')->where('status', 'approved')->whereNotNull('invoice_id');
        \App\Support\FacilityAccess::scopeProjects($certificates, 'product_id');

        return Invoice::where('facility_id', $facilityId)->where('invoice_type', FinancialStatsService::PURCHASE_TYPE)
            ->whereIn('status', ['sent', 'overdue'])->where('remaining_amount', '>', 0)
            ->whereIn('id', $certificates->select('invoice_id'));
    }

    private function prepareSettlement(int $facilityId, array $data): Payment
    {
        abort_unless(\App\Support\FacilityAccess::can(Auth::user(), 'payments.edit'), 403);
        $invoice = $this->openCertificateBills($facilityId)->whereKey($data['invoice_id'])->lockForUpdate()->first();
        $amount = round((float) $data['amount'], 2);
        if (!$invoice || $data['kind'] !== 'payment' || $amount <= 0 || $amount > (float) $invoice->remaining_amount
            || round((float) ($data['expected_balance'] ?? -1), 2) !== (float) $invoice->remaining_amount) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'invoice_id' => __('تحقق من مبلغ الصرف ورصيد الفاتورة الحالي، ثم أعد اختيار الفاتورة.'),
            ]);
        }
        $invoice->paid_amount = round((float) $invoice->paid_amount + $amount, 2);
        $invoice->remaining_amount = round((float) $invoice->remaining_amount - $amount, 2);
        if ((float) $invoice->remaining_amount === 0.0) {
            $invoice->status = 'paid';
        }
        $invoice->save();

        // Confirm after linking the numbered voucher so Payment's saved hook reuses it.
        return Payment::create([
            'facility_id' => $facilityId, 'invoice_id' => $invoice->id, 'status' => 'pending',
            'amount' => $amount, 'payment_date' => $data['voucher_date'], 'created_by' => Auth::id(),
            'payment_method' => $data['method'] === 'card' ? 'credit_card' : $data['method'],
            'reference_number' => $data['reference'] ?? null,
        ]);
    }

    /** Manual voucher: posts cash/bank against the chosen account. */
    public function createVoucher(int $facilityId, array $data): Voucher
    {
        return \App\Services\JournalService::batch(function () use ($facilityId, $data) {
            $date = Carbon::parse($data['voucher_date']);
            [$seq, $number] = $this->nextVoucherNumber($facilityId, $data['kind'], $date->year);
            $cash = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($data['cash_account_id']);
            $payment = null;
            if (!empty($data['invoice_id'])) {
                abort_unless($this->cashAccounts($facilityId)->contains('id', $cash->id), 422, __('اختر حساب صندوق أو بنك نشط.'));
                $counter = ChartOfAccount::forCode($facilityId, '2100');
                abort_unless($counter?->is_active && $counter->id !== $cash->id, 422, __('تحقق من حساب ذمم الموردين 2100.'));
                $payment = $this->prepareSettlement($facilityId, $data);
                $data['product_id'] = \App\Models\PaymentCertificate::where('facility_id', $facilityId)
                    ->where('invoice_id', $payment->invoice_id)->value('product_id');
            } else {
                $counter = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($data['counter_account_id']);
            }

            $voucher = Voucher::create([
                'facility_id' => $facilityId,
                'kind' => $data['kind'],
                'year' => $date->year,
                'seq' => $seq,
                'number' => $number,
                'voucher_date' => $date->toDateString(),
                'amount' => $data['amount'],
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'cash_account_id' => $cash->id,
                'counter_account_id' => $counter->id,
                'payment_id' => $payment?->id,
                'invoice_id' => $payment?->invoice_id,
                'product_id' => $data['product_id'] ?? null,
                'status' => 'posted',
                'created_by' => Auth::id(),
            ]);
            $voucher->syncTranslations([[
                'locale' => app()->getLocale(),
                'party_name' => $data['party_name'] ?? null,
                'description' => $data['description'] ?? null,
            ]], ['party_name', 'description'], 'party_name');

            $label = ($data['kind'] === 'receipt' ? __('سند قبض') : __('سند صرف')) . ' ' . $number . (!empty($data['party_name']) ? ' — ' . $data['party_name'] : '');
            $centerId = $payment ? CostCenterService::forProject($voucher->project)->id : null;
            $receipt = $data['kind'] === 'receipt';
            foreach ([[$cash, $receipt ? 'debit' : 'credit'], [$counter, $receipt ? 'credit' : 'debit']] as [$acc, $side]) {
                AccountingEntry::create([
                    'entry_type' => $side,
                    'account_id' => $acc->id,
                    'account_type' => $acc->account_type,
                    'amount' => $data['amount'],
                    'description' => $label,
                    'cost_center_id' => $centerId,
                    'reference_type' => 'voucher',
                    'reference_id' => $voucher->id,
                    'facility_id' => $facilityId,
                    'entry_date' => $date->toDateString(),
                ]);
            }

            $payment?->update(['status' => 'confirmed']);

            return $voucher;
        });
    }

    /**
     * Voucher document for a confirmed payment (no new entries: the payment already posted).
     * Customer payments get a receipt voucher; payments of supplier bills get a payment voucher.
     */
    public function voucherForPayment(Payment $payment): Voucher
    {
        if ($existing = Voucher::where('payment_id', $payment->id)->first()) {
            return $existing;
        }

        return \App\Services\JournalService::batch(function () use ($payment) {
            $date = Carbon::parse($payment->payment_date ?? $payment->created_at ?? now());
            $isSupplier = $payment->invoice?->invoice_type === FinancialStatsService::PURCHASE_TYPE;
            $kind = $isSupplier ? 'payment' : 'receipt';
            [$seq, $number] = $this->nextVoucherNumber($payment->facility_id, $kind, $date->year);
            $cashId = ChartOfAccount::forCode((int) ($payment->facility_id), $payment->payment_method === 'cash' ? '1100' : '1200')?->id
                ?? ChartOfAccount::forCode((int) ($payment->facility_id), '1100')?->id;

            $voucher = Voucher::create([
                'facility_id' => $payment->facility_id,
                'kind' => $kind,
                'year' => $date->year,
                'seq' => $seq,
                'number' => $number,
                'voucher_date' => $date->toDateString(),
                'amount' => $payment->amount,
                'method' => in_array($payment->payment_method, Voucher::METHODS, true) ? $payment->payment_method : 'bank_transfer',
                'reference' => $payment->reference_number ?: $payment->transaction_id,
                'cash_account_id' => $cashId,
                'payment_id' => $payment->id,
                'invoice_id' => $payment->invoice_id,
                'status' => 'posted',
                'created_by' => Auth::id() ?? $payment->created_by,
            ]);
            $client = $isSupplier
                ? $this->supplierName($payment->invoice)
                : ($payment->invoice?->contract?->client_display_name ?? $payment->contract?->client_display_name);
            $voucher->syncTranslations([[
                'locale' => app()->getLocale(),
                'party_name' => $client ?: ($isSupplier ? __('مورد') : __('عميل')),
                'description' => __('سداد فاتورة') . ' ' . ($payment->invoice?->invoice_number ?? ''),
            ]], ['party_name', 'description'], 'party_name');

            return $voucher;
        });
    }

    /** Supplier of a vendor bill: VINV-<PO reference> → purchase order → supplier facility. */
    private function supplierName(?Invoice $invoice): ?string
    {
        $ref = $invoice && str_starts_with((string) $invoice->invoice_number, 'VINV-') ? substr($invoice->invoice_number, 5) : null;
        $po = $ref ? DB::table('purchase_orders')->where('facility_id', $invoice->facility_id)->where('reference', $ref)->first(['supplier_facility_id', 'supplier_name']) : null;
        $supplier = $po?->supplier_facility_id ? Facility::find($po->supplier_facility_id) : null;
        if (!$supplier) {
            return $po?->supplier_name;
        }
        $t = $supplier->translations?->firstWhere('locale', app()->getLocale()) ?? $supplier->translations?->first();

        return $t->name ?? $supplier->name ?? null;
    }

    /** Void keeps the number (no gaps) and reverses the voucher's own entries. */
    public function voidVoucher(Voucher $voucher): void
    {
        abort_if($voucher->status === 'void', 422, __('السند ملغى من قبل'));
        \App\Services\JournalService::batch(function () use ($voucher) {
            $voucher = Voucher::whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            abort_if($voucher->status === 'void', 422, __('السند ملغى من قبل'));
            if ($voucher->payment_id) {
                // Other payment vouchers only document an existing posting and cannot be voided here.
                abort_unless($voucher->kind === 'payment' && $voucher->counter_account_id && $voucher->invoice_id
                    && \App\Support\FacilityAccess::can(Auth::user(), 'payments.edit')
                    && \App\Support\FacilityAccess::canSeeProject(Auth::user(), $voucher->product_id), 403);
                $bill = Invoice::where('facility_id', $voucher->facility_id)->where('invoice_type', 'purchase')
                    ->lockForUpdate()->findOrFail($voucher->invoice_id);
                $payment = Payment::where('facility_id', $voucher->facility_id)->where('invoice_id', $bill->id)
                    ->where('status', 'confirmed')->lockForUpdate()->findOrFail($voucher->payment_id);
                abort_if($bill->paid_amount < $voucher->amount || $payment->amount !== $voucher->amount, 422, __('تحقق من رصيد الفاتورة.'));
                $payment->update(['status' => 'refunded']);
                $bill->paid_amount = round($bill->paid_amount - $voucher->amount, 2);
                $bill->remaining_amount = round($bill->remaining_amount + $voucher->amount, 2);
                if ($bill->status === 'paid') {
                    $bill->status = $bill->due_date && Carbon::parse($bill->due_date)->lt(today()) ? 'overdue' : 'sent';
                }
                $bill->save();
            }
            AccountingEntry::where('reference_type', 'voucher')->where('reference_id', $voucher->id)->where('is_reversed', false)->get()
                ->each(fn ($e) => $e->reverse(Auth::id(), __('إلغاء سند') . ' ' . $voucher->number));
            $voucher->update(['status' => 'void', 'voided_at' => now()]);
        });
    }

    // ================================================================= VAT return

    /**
     * Figures for ZATCA's VAT return form. Sales/purchases come from invoices
     * issued in the period; VAT is also cross-checked with the ledger
     * (2110 output VAT, 1140 input VAT).
     */
    public function vatReturn(int $facilityId, string $from, string $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();
        $purchase = FinancialStatsService::PURCHASE_TYPE;

        // Invoices cancelled by a credit note stay in the period they were issued in (that return may
        // already be filed); the credit note is an adjustment in the period it was issued.
        $creditNoteDates = AccountingEntry::where('facility_id', $facilityId)->where('reference_type', 'invoice_cancel')
            ->selectRaw('reference_id, MIN(entry_date) as d')->groupBy('reference_id')->pluck('d', 'reference_id');
        $cols = ['id', 'invoice_type', 'amount', 'discount_amount', 'tax_amount', 'net_amount', 'status', 'tax_category'];

        // The tax point is the day the invoice was issued (posted), not the day its draft was created
        $issuedDates = AccountingEntry::where('facility_id', $facilityId)->where('reference_type', 'invoice')
            ->selectRaw('reference_id, MIN(entry_date) as d')->groupBy('reference_id')->pluck('d', 'reference_id');
        $issuedHere = $issuedDates->filter(fn ($d) => $d >= $from->toDateString() && $d <= $to->toDateString())->keys();

        $invoices = Invoice::where('facility_id', $facilityId)
            ->where('status', '!=', 'draft')
            ->where(fn ($q) => $q->where('status', '!=', 'cancelled')->orWhereIn('id', $creditNoteDates->keys()))
            ->where(fn ($q) => $q->whereIn('id', $issuedHere)
                ->orWhere(fn ($n) => $n->whereNotIn('id', $issuedDates->keys())->whereBetween('created_at', [$from, $to])))
            ->get($cols);
        $cancelledHere = $creditNoteDates->filter(fn ($d) => $d >= $from->toDateString() && $d <= $to->toDateString())->keys();
        $creditNotes = $cancelledHere->isEmpty() ? collect() : Invoice::where('facility_id', $facilityId)->whereIn('id', $cancelledHere)->get($cols);

        $base = fn ($i) => (float) $i->net_amount > 0 ? (float) $i->net_amount - (float) $i->tax_amount : (float) $i->amount - (float) $i->discount_amount;
        $refund = fn ($i) => $i->invoice_type === 'refund';

        $sales = $invoices->where('invoice_type', '!=', $purchase);
        $purchases = $invoices->where('invoice_type', $purchase);
        $salesCn = $creditNotes->where('invoice_type', '!=', $purchase)->reject($refund);
        $purchCn = $creditNotes->where('invoice_type', $purchase);

        // VAT category of each invoice: exempt supplies go to box 5 (sales) / 11 (purchases), zero-rated to 3 / 10,
        // out-of-scope supplies are not reported. Older invoices without a category: VAT > 0 standard, else zero-rated.
        $cat = fn ($i) => $i->tax_category ?: 'standard';
        $isStd = fn ($i) => $cat($i) === 'standard' && (float) $i->tax_amount > 0;
        $isZero = fn ($i) => $cat($i) === 'zero_rated' || ($cat($i) === 'standard' && (float) $i->tax_amount <= 0);
        $isExport = fn ($i) => $cat($i) === 'export';
        $isExempt = fn ($i) => $cat($i) === 'exempt';
        $stdSales = $sales->filter(fn ($i) => $isStd($i) && !$refund($i));
        $salesAdj = $sales->filter($refund);
        $zeroSales = $sales->filter(fn ($i) => $isZero($i) && !$refund($i));
        $exemptSales = $sales->filter(fn ($i) => $isExempt($i) && !$refund($i));
        $exportSales = $sales->filter(fn ($i) => $isExport($i) && !$refund($i));
        $stdPurch = $purchases->filter($isStd);
        $zeroPurch = $purchases->filter($isZero);
        $exemptPurch = $purchases->filter($isExempt);
        $std = fn ($c) => $c->filter($isStd);
        $zero = fn ($c) => $c->filter($isZero);
        $exempt = fn ($c) => $c->filter($isExempt);

        $box = fn ($amount, $adj, $vat) => ['amount' => round($amount, 2), 'adjustment' => round($adj, 2), 'vat' => round($vat, 2)];
        $foreign = WithholdingTaxService::vatBoxes($facilityId, $from, $to);
        $boxes = [
            1 => $box($stdSales->sum($base), -$salesAdj->sum($base) - $std($salesCn)->sum($base), $stdSales->sum('tax_amount') - $salesAdj->sum('tax_amount') - $std($salesCn)->sum('tax_amount')),
            2 => $box(0, 0, 0),
            3 => $box($zeroSales->sum($base), -$zero($salesCn)->sum($base), 0),
            4 => $box($exportSales->sum($base), -$creditNotes->filter($isExport)->where('invoice_type', '!=', $purchase)->reject($refund)->sum($base), 0),
            5 => $box($exemptSales->sum($base), -$exempt($salesCn)->sum($base), 0),
            7 => $box($stdPurch->sum($base), -$std($purchCn)->sum($base), $stdPurch->sum('tax_amount') - $std($purchCn)->sum('tax_amount')),
            // Imports (VAT paid at customs) and imported services under the reverse charge, from the
            // payments to non-residents register
            8 => $foreign[8],
            9 => $foreign[9],
            10 => $box($zeroPurch->sum($base), -$zero($purchCn)->sum($base), 0),
            11 => $box($exemptPurch->sum($base), -$exempt($purchCn)->sum($base), 0),
        ];
        $sum = fn (array $keys, string $col) => round(collect($keys)->sum(fn ($k) => $boxes[$k][$col]), 2);
        $boxes[6] = ['amount' => $sum([1, 2, 3, 4, 5], 'amount'), 'adjustment' => $sum([1, 2, 3, 4, 5], 'adjustment'), 'vat' => $sum([1, 2, 3, 4, 5], 'vat')];
        $boxes[12] = ['amount' => $sum([7, 8, 9, 10, 11], 'amount'), 'adjustment' => $sum([7, 8, 9, 10, 11], 'adjustment'), 'vat' => $sum([7, 8, 9, 10, 11], 'vat')];
        ksort($boxes);

        // Input VAT apportionment (Implementing Regulations Art. 51): with exempt sales in the period only the
        // taxable share of input VAT is recoverable — taxable supplies / (taxable + exempt supplies).
        $taxable = $boxes[1]['amount'] + $boxes[1]['adjustment'] + $boxes[2]['amount'] + $boxes[3]['amount'] + $boxes[3]['adjustment'] + $boxes[4]['amount'];
        $exemptTotal = $boxes[5]['amount'] + $boxes[5]['adjustment'];
        $apportionment = null;
        $inputVat = $boxes[12]['vat'];
        if ($exemptTotal > 0.004) {
            $ratio = ($taxable + $exemptTotal) > 0 ? max(0, $taxable) / ($taxable + $exemptTotal) : 0;
            $recoverable = round($inputVat * $ratio, 2);
            $apportionment = [
                'taxable_supplies' => round($taxable, 2),
                'exempt_supplies' => round($exemptTotal, 2),
                'ratio' => round($ratio * 100, 2),
                'input_vat' => round($inputVat, 2),
                'recoverable' => $recoverable,
                'non_recoverable' => round($inputVat - $recoverable, 2),
            ];
            $inputVat = $recoverable;
        }
        // Reverse-charge VAT (box 9) is due as output tax and recovered as input tax in the same return
        $reverseChargeOutput = $boxes[9]['vat'];
        $netThisPeriod = round($boxes[6]['vat'] + $reverseChargeOutput - $inputVat, 2);
        $previous = VatReturn::where('facility_id', $facilityId)->whereDate('period_to', '<', $from)->orderByDesc('period_to')->first();
        $carried = $previous && (float) $previous->net_vat < 0 ? abs((float) $previous->net_vat) : 0.0;

        // Ledger cross-check
        $ledger = function (string $code, string $plus) use ($facilityId, $from, $to) {
            $id = ChartOfAccount::forCode((int) ($facilityId), $code)?->id;
            if (!$id) {
                return null;
            }
            $rows = AccountingEntry::where('account_id', $id)->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])->get(['entry_type', 'amount']);

            return round($rows->sum(fn ($e) => $e->entry_type === $plus ? (float) $e->amount : -(float) $e->amount), 2);
        };
        $ledgerOutput = $ledger('2110', 'credit');
        $ledgerInput = $ledger('1140', 'debit');

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'boxes' => $boxes,
            'box13' => $netThisPeriod,
            'reverse_charge_output' => $reverseChargeOutput,
            'box14' => 0.0,
            'box15' => $carried,
            'apportionment' => $apportionment,
            'net_due' => round($netThisPeriod - $carried, 2),
            'counts' => ['sales' => $sales->count(), 'purchases' => $purchases->count()],
            'ledger' => [
                'output' => $ledgerOutput,
                'input' => $ledgerInput,
                'output_diff' => $ledgerOutput === null ? null : round($ledgerOutput - $boxes[6]['vat'] - $boxes[9]['vat'], 2),
                'input_diff' => $ledgerInput === null ? null : round($ledgerInput - $boxes[12]['vat'], 2),
            ],
            'filed' => VatReturn::where('facility_id', $facilityId)->whereDate('period_from', $from)->whereDate('period_to', $to)->first(),
        ];
    }

    public function fileVatReturn(int $facilityId, string $from, string $to, ?string $reference): VatReturn
    {
        $r = $this->vatReturn($facilityId, $from, $to);
        abort_if($r['filed'], 422, __('الإقرار لهذه الفترة مقدم من قبل'));
        $figures = collect($r)->except(['filed'])->all();

        return VatReturn::create([
            'facility_id' => $facilityId,
            'period_from' => $r['from'],
            'period_to' => $r['to'],
            'figures' => $figures,
            'net_vat' => $r['net_due'],
            'status' => 'filed',
            'filed_at' => now(),
            'zatca_reference' => $reference,
            'created_by' => Auth::id(),
        ]);
    }
}

<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Offer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\AccountingEntry;
use Illuminate\Support\Facades\DB;

class ContractService
{
    /**
     * إنشاء عقد جديد
     */
    public function createContract(array $data)
    {
        return DB::transaction(function () use ($data) {
            // إنشاء العقد
            $contract = Contract::create($data);
            
            // توليد رقم العقد
            $contract->generateContractNumber()->save();
            
            // حساب العمولة
            $contract->calculateCommission()->save();
            
            // إنشاء الفواتير حسب نوع العقد
            $this->createInvoicesForContract($contract);
            
            // No ledger entries at signing: revenue and receivables are booked by each invoice when it is issued
            // (posting the whole contract here as well counted the same revenue twice).
            
            return $contract;
        });
    }

    /**
     * إنشاء الفواتير للعقد
     */
    public function createInvoicesForContract(Contract $contract)
    {
        if ($contract->contract_type === 'sale') {
            // عقد بيع - فاتورة واحدة
            $this->createSaleInvoice($contract);
        } elseif ($contract->contract_type === 'execution') {
            // عقد تنفيذ/مقاولات - دفعة مقدمة + مستخلصات بعدد الأقساط
            $this->createExecutionInvoices($contract);
        } else {
            // عقد إيجار - فواتير متعددة حسب المدة
            $this->createRentInvoices($contract);
        }
    }

    /**
     * إنشاء فاتورة البيع
     */
    private function createSaleInvoice(Contract $contract)
    {
        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => $this->generateInvoiceNumber($contract, 'SALE'),
            'invoice_type' => 'sale',
            'amount' => $contract->total_amount,
            'due_date' => now()->addDays(30), // 30 يوم للدفع
            'remaining_amount' => $contract->total_amount,
            'status' => 'draft',
            'facility_id' => $contract->facility_id,
            'created_by' => $contract->created_by,
        ]);

        // إنشاء فاتورة العربون إذا كان موجود
        if ($contract->deposit_amount > 0) {
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'DEPOSIT'),
                'invoice_type' => 'deposit',
                'amount' => $contract->deposit_amount,
                'due_date' => now()->addDays(7), // 7 أيام للعربون
                'remaining_amount' => $contract->deposit_amount,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }

        // إنشاء فاتورة العمولة
        if ($contract->commission_amount > 0) {
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'COMMISSION'),
                'invoice_type' => 'commission',
                'amount' => $contract->commission_amount,
                'due_date' => now()->addDays(30),
                'remaining_amount' => $contract->commission_amount,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }
    }

    /**
     * فواتير عقد التنفيذ: العربون كدفعة مقدمة، والباقي مقسم على مستخلصات شهرية
     * (أو موزعة على مدة العقد إذا كان له تاريخ نهاية).
     */
    private function createExecutionInvoices(Contract $contract)
    {
        $total = (float) $contract->total_amount;
        $down = min((float) ($contract->deposit_amount ?? 0), $total);
        $count = max(1, (int) ($contract->total_installments ?: 1));
        $start = $contract->start_date ? $contract->start_date->copy() : now();
        $months = $contract->end_date ? max(1, $start->diffInMonths($contract->end_date)) : $count;
        $step = max(1, intdiv($months, $count));

        if ($down > 0) {
            // Advance payment: VAT is due on it when received; it is recovered later from the certificates
            $tax = round($down * ContractingService::VAT, 2);
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'DOWN'),
                'invoice_type' => 'down_payment',
                'amount' => $down,
                'tax_rate' => ContractingService::VAT,
                'tax_amount' => $tax,
                'net_amount' => $down + $tax,
                'due_date' => $start->copy()->addDays(7),
                'remaining_amount' => $down + $tax,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }

        // Contracting work is billed through payment certificates (المستخلصات) on the measured progress.
        // Fixed instalment claims are created only when the contract sets an instalment plan on purpose.
        if (blank($contract->payment_frequency)) {
            return;
        }

        $rest = round($total - $down, 2);
        if ($rest <= 0) {
            return;
        }

        $each = floor($rest / $count * 100) / 100;
        for ($i = 1; $i <= $count; $i++) {
            $amount = $i === $count ? round($rest - $each * ($count - 1), 2) : $each;
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'CLAIM', $i),
                'invoice_type' => 'progress_claim',
                'installment_number' => $i,
                'amount' => $amount,
                'due_date' => $start->copy()->addMonths($i * $step),
                'remaining_amount' => $amount,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }
    }

    /**
     * إنشاء فواتير الإيجار
     */
    private function createRentInvoices(Contract $contract)
    {
        // total_amount is the rent for the whole term. It is split into equal instalments by the payment
        // frequency, each due at the start of its period (rent is paid in advance).
        $total = round((float) $contract->total_amount, 2);
        $start = $contract->start_date ? $contract->start_date->copy() : now()->startOfDay();
        $step = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12][$contract->payment_frequency] ?? null;
        $termMonths = $contract->end_date ? max(1, (int) round($start->floatDiffInMonths($contract->end_date->copy()->addDay()))) : null;

        if ($step && $termMonths) {
            $count = max(1, (int) ceil($termMonths / $step));
        } else {
            $count = max(1, (int) ($contract->total_installments ?: 1));
            $step = $step ?: ($termMonths ? max(1, intdiv($termMonths, $count)) : 1);
        }
        // the contract shows the same number of instalments as the invoices it gets
        if ((int) $contract->total_installments !== $count) {
            $contract->forceFill(['total_installments' => $count])->saveQuietly();
        }

        $each = floor($total / $count * 100) / 100;
        for ($i = 0; $i < ($total > 0 ? $count : 0); $i++) {
            $amount = $i === $count - 1 ? round($total - $each * ($count - 1), 2) : $each;

            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'RENT', $i + 1),
                'invoice_type' => 'rent',
                'installment_number' => $i + 1,
                'amount' => $amount,
                'due_date' => $start->copy()->addMonths($i * $step),
                'remaining_amount' => $amount,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }

        // فاتورة العربون
        if ($contract->deposit_amount > 0) {
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => $this->generateInvoiceNumber($contract, 'DEPOSIT'),
                'invoice_type' => 'deposit',
                'amount' => $contract->deposit_amount,
                'due_date' => now()->addDays(7),
                'remaining_amount' => $contract->deposit_amount,
                'status' => 'draft',
                'facility_id' => $contract->facility_id,
                'created_by' => $contract->created_by,
            ]);
        }
    }

    /**
     * إنشاء القيود المحاسبية للعقد
     */
    public function createAccountingEntriesForContract(Contract $contract)
    {
        // قيد الإيراد
        AccountingEntry::createRevenueEntry(
            $contract->total_amount,
            "إيراد عقد {$contract->contract_number}",
            $contract->id,
            $contract->facility_id,
            'contract',
            $contract->id
        );

        // قيد الذمم المدينة
        AccountingEntry::createReceivableEntry(
            $contract->total_amount,
            "ذمم مدينة - عقد {$contract->contract_number}",
            $contract->id,
            $contract->facility_id,
            'contract',
            $contract->id
        );

        // قيد العمولة
        if ($contract->commission_amount > 0) {
            AccountingEntry::createCommissionEntry(
                $contract->commission_amount,
                "عمولة عقد {$contract->contract_number}",
                $contract->id,
                $contract->facility_id,
                'contract',
                $contract->id
            );
        }

        // قيد الالتزام (العربون)
        if ($contract->deposit_amount > 0) {
            AccountingEntry::createLiabilityEntry(
                $contract->deposit_amount,
                "عربون عقد {$contract->contract_number}",
                $contract->id,
                $contract->facility_id,
                'contract',
                $contract->id
            );
        }
    }

    /**
     * تسجيل دفعة
     */
    public function recordPayment(array $data, bool $autoConfirm = true)
    {
        return DB::transaction(function () use ($data, $autoConfirm) {
            // إنشاء الدفعة
            $payment = Payment::create($data);

            if ($autoConfirm) {
                // تأكيد الدفعة
                $payment->confirm();

                // إنشاء القيود المحاسبية للدفعة
                $this->createAccountingEntriesForPayment($payment);
            }

            return $payment;
        });
    }

    /**
     * إنشاء القيود المحاسبية للدفعة
     */
    public function createAccountingEntriesForPayment(Payment $payment)
    {
        // One posting path for every receipt: bank/cash debit, receivable credit, on real accounts
        $payment->updateContractPaymentStatus();
        $payment->createAccountingEntries();
    }


    /**
     * توليد رقم الفاتورة
     */
    private function generateInvoiceNumber(Contract $contract, string $type, int $sequence = null)
    {
        $prefix = $type;
        $date = date('Ymd');
        $contractId = str_pad($contract->id, 4, '0', STR_PAD_LEFT);
        $sequence = $sequence ? str_pad($sequence, 2, '0', STR_PAD_LEFT) : '01';
        
        return "{$prefix}-{$date}-{$contractId}-{$sequence}";
    }

    /**
     * تحديث حالة العقد
     */
    public function updateContractStatus(Contract $contract, string $status)
    {
        $contract->status = $status;
        $contract->save();

        // A signed execution contract means the work is on: move the project to the "execution" stage
        // (it was created at "idea" with a 72-hour deadline that makes no sense once there is a contract).
        if ($status === 'active' && $contract->contract_type === 'execution' && $contract->product) {
            $project = $contract->product;
            $stages = \App\Models\CategoryProductLifecycleStage::where('category_id', $project->category_id)->orderBy('order')->get();
            $exec = $stages->firstWhere('key', 'execution');
            $current = $stages->firstWhere('id', $project->lifecycle_stage_id);
            if ($exec && (!$current || $current->order < $exec->order)) {
                $project->update(['lifecycle_stage_id' => $exec->id, 'stage_entered_at' => now()]);
            }
        }
        
        return $contract;
    }

    /**
     * إلغاء العقد
     *
     * The contract itself posts nothing (revenue comes from issued invoices), so cancelling it
     * books nothing on its own. Its open invoices are cancelled one by one through
     * Invoice::cancel(), which reverses what each one posted. Invoices with money already
     * received stay open: the receipts must be refunded first, or the invoice kept.
     * The contract's kept_invoices relation lists the invoice numbers left open.
     */
    public function cancelContract(Contract $contract, string $reason = null)
    {
        return DB::transaction(function () use ($contract, $reason) {
            $contract->status = 'cancelled';
            $contract->save();

            $kept = [];
            $contract->invoices()->whereNotIn('status', ['paid', 'cancelled'])->get()
                ->each(function (Invoice $invoice) use (&$kept, $reason, $contract) {
                    if ((float) $invoice->paid_amount > 0) {
                        $kept[] = $invoice->invoice_number;
                        return;
                    }
                    $invoice->cancel(__('إلغاء عقد') . ' ' . $contract->contract_number . ($reason ? ' — ' . $reason : ''));
                });
            $contract->setRelation('kept_invoices', collect($kept));

            return $contract;
        });
    }
}

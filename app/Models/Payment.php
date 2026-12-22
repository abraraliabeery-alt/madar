<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use \App\Models\Concerns\Auditable;
    use HasFactory, SoftDeletes, Concerns\GuardsClosedPeriods;

    protected static function booted(): void
    {
        // Every confirmed payment gets its numbered receipt / payment voucher automatically
        static::saved(function (Payment $payment) {
            if (($payment->getAttributes()['status'] ?? null) !== 'confirmed' || !($payment->wasRecentlyCreated || $payment->wasChanged('status'))) {
                return;
            }
            if (!ChartOfAccount::forCode((int) $payment->facility_id, '1100') && !ChartOfAccount::forCode((int) $payment->facility_id, '1200')) {
                return;
            }
            app(\App\Services\AccountingControlsService::class)->voucherForPayment($payment);
        });
    }
    public function periodDate()
    {
        return $this->payment_date ?? now();
    }

    public function originalPeriodDate()
    {
        return $this->getOriginal('payment_date');
    }

    public function lockedFields(): array
    {
        return ['amount', 'payment_date', 'status', 'invoice_id', 'contract_id', 'facility_id', 'processing_fee', 'discount_applied'];
    }

    protected $fillable = [
        'invoice_id',
        'contract_id',
        'payment_method', // 'cash', 'bank_transfer', 'credit_card', 'check', 'online'
        'amount',
        'payment_date',
        'reference_number',
        'bank_name',
        'check_number',
        'notes',
        'status', // 'pending', 'confirmed', 'failed', 'refunded'
        'facility_id',
        'created_by',
        'payment_reference', // مرجع الدفع
        'bank_reference', // مرجع البنك
        'transaction_id', // معرف المعاملة
        'processing_fee', // رسوم المعالجة
        'payment_gateway', // بوابة الدفع
        'gateway_response', // استجابة البوابة (JSON)
        'installment_number', // رقم القسط
        'late_fee_paid', // رسوم التأخير المدفوعة
        'discount_applied', // الخصم المطبق
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'processing_fee' => 'decimal:2',
        'gateway_response' => 'array',
        'late_fee_paid' => 'decimal:2',
        'discount_applied' => 'decimal:2',
        'installment_number' => 'integer',
    ];

    // العلاقات
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Polymorphic relationship for statuses
    public function statuses()
    {
        return $this->morphToMany(Status::class, 'statusable', 'statusables');
    }

    // Accessor to get the current status
    public function getStatusAttribute($value)
    {
        return $this->statuses()->latest()->first() ?? $value;
    }

    // Scopes
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopeByMethod($query, $method)
    {
        return $query->where('payment_method', $method);
    }

    // Accessors
    public function getFormattedAmountAttribute()
    {
        return number_format($this->amount, 2) . __(' ريال');
    }

    // Methods
    /** The stored status (the accessor may return a polymorphic Status model instead). */
    public function rawStatus(): ?string
    {
        return $this->getAttributes()['status'] ?? null;
    }

    public function confirm()
    {
        // A second click (or a retried request) must not add the money to the invoice twice
        if ($this->rawStatus() === 'confirmed') {
            return;
        }
        $this->status = 'confirmed';
        $this->save();

        // تحديث الفاتورة
        if ($this->invoice) {
            $this->invoice->paid_amount += $this->amount;
            $this->invoice->calculateRemainingAmount();
            $this->invoice->save();

            // إذا تم دفع كامل المبلغ
            if ($this->invoice->remaining_amount <= 0) {
                $this->invoice->markAsPaid();
            }
        }
    }

    /**
     * A pending payment that never arrived is simply marked failed. A confirmed one
     * (e.g. a cheque that bounced after it was recorded) is undone in full: see undoReceipt().
     */
    public function fail()
    {
        if ($this->rawStatus() === 'confirmed') {
            $this->undoReceipt('failed', __('شيك مرتجع / دفعة مرفوضة'));
            return;
        }
        $this->status = 'failed';
        $this->save();
    }

    public function refund()
    {
        if ($this->rawStatus() !== 'confirmed') {
            throw new \DomainException(__('لا يمكن استرداد دفعة غير مؤكدة'));
        }
        $this->undoReceipt('refunded', __('استرداد دفعة'));
    }

    /**
     * Undo a confirmed receipt: reverse its ledger entries on today's date (the original
     * period may already be closed), put the amount back on the invoice, and void its voucher.
     */
    public function undoReceipt(string $newStatus, string $reason): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($newStatus, $reason) {
            $fresh = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($fresh->rawStatus() !== 'confirmed') {
                throw new \DomainException(__('الدفعة ليست مؤكدة'));
            }
            // Supplier payments post on the payables side (from the purchase order), not as a customer receipt
            if ($this->invoice?->invoice_type === \App\Services\FinancialStatsService::PURCHASE_TYPE) {
                throw new \DomainException(__('هذه دفعة لمورد؛ تعالج من أمر الشراء وليس كاسترداد عميل'));
            }

            $this->reverseAccountingEntries($reason);

            // status is a locked field in a closed period: the reversal above is dated today, so update quietly
            self::whereKey($this->id)->update(['status' => $newStatus, 'updated_at' => now()]);
            $this->setRawAttributes(array_merge($this->getAttributes(), ['status' => $newStatus]), true);

            if ($invoice = $this->invoice) {
                $invoice->paid_amount = max(0, round((float) $invoice->paid_amount - (float) $this->amount, 2));
                $invoice->calculateRemainingAmount();
                if ($invoice->status === 'paid' && $invoice->remaining_amount > 0) {
                    $invoice->status = $invoice->due_date && now()->toDateString() > \Carbon\Carbon::parse($invoice->due_date)->toDateString() ? 'overdue' : 'sent';
                }
                $invoice->saveQuietly();
            }

            Voucher::where('payment_id', $this->id)->where('status', '!=', 'void')
                ->update(['status' => 'void', 'voided_at' => now()]);
        });
    }

    public function isConfirmed()
    {
        return $this->status === 'confirmed';
    }

    public function isPending()
    {
        return $this->status === 'pending';
    }

    public function isFailed()
    {
        return $this->status === 'failed';
    }

    public function isRefunded()
    {
        return $this->status === 'refunded';
    }

    /**
     * Create accounting entries for this payment
     */
    public function createAccountingEntries()
    {
        return \App\Services\JournalService::batch(fn () => $this->postLedgerLines(), ['reference_type' => 'payment', 'reference_id' => $this->id, 'description' => __('دفعة مستلمة') . ' ' . $this->reference_number]);
    }

    private function postLedgerLines()
    {
        // Once only, and only for money actually received (a pending cheque is not cash yet)
        if (($this->getAttributes()['status'] ?? null) !== 'confirmed'
            || $this->ownEntries()->exists()) {
            return;
        }

        // تقليل الذمم — قيد دائن على حساب العملاء بتاريخ الدفعة (نفس تاريخ قيد النقدية، فالقيد متوازن في كل فترة)
        $receivable = ChartOfAccount::forCode((int) ($this->facility_id), '1300');
        AccountingEntry::create([
            'entry_type' => 'credit',
            'account_id' => $receivable?->id,
            'account_type' => 'asset',
            'amount' => $this->amount,
            'description' => "دفعة مستلمة - {$this->reference_number}",
            'contract_id' => $this->contract_id,
            'facility_id' => $this->facility_id,
            'reference_type' => 'payment',
            'reference_id' => $this->id,
            'entry_date' => $this->payment_date,
        ]);

        // إضافة النقدية — على حساب الصندوق (1100) للنقد، والبنك (1200) لغيره، عشان تظهر في التسوية البنكية
        $cashAccountId = ChartOfAccount::forCode((int) ($this->facility_id), $this->payment_method === 'cash' ? '1100' : '1200')?->id
            ?? ChartOfAccount::forCode((int) ($this->facility_id), '1100')?->id;
        AccountingEntry::create([
            'entry_type' => 'debit',
            'account_id' => $cashAccountId,
            'account_type' => $cashAccountId ? 'asset' : 'cash',
            'amount' => $this->amount,
            'description' => "نقدية - دفعة {$this->reference_number}",
            'contract_id' => $this->contract_id,
            'facility_id' => $this->facility_id,
            'reference_type' => 'payment',
            'reference_id' => $this->id,
            'entry_date' => $this->payment_date,
        ]);

        // إذا كان هناك رسوم معالجة
        // The gateway/bank keeps the fee: expense on one side, less money in the bank on the other
        if ($this->processing_fee > 0) {
            $feeAccountId = ChartOfAccount::forCode((int) ($this->facility_id), \App\Support\ContractingLedger::code((int) $this->facility_id, 'overheads'))?->id;
            foreach ([['debit', $feeAccountId, 'expense'], ['credit', $cashAccountId, 'asset']] as [$side, $accountId, $type]) {
                AccountingEntry::create([
                    'entry_type' => $side,
                    'account_id' => $accountId,
                    'account_type' => $type,
                    'amount' => $this->processing_fee,
                    'description' => "رسوم معالجة - {$this->reference_number}",
                    'contract_id' => $this->contract_id,
                    'facility_id' => $this->facility_id,
                    'reference_type' => 'payment',
                    'reference_id' => $this->id,
                    'entry_date' => $this->payment_date,
                ]);
            }
        }
    }

    /**
     * Reverse accounting entries for refund
     */
    /** The ledger lines this customer payment posted (supplier payments share the reference_type, so match by text too). */
    public function ownEntries()
    {
        return AccountingEntry::where('facility_id', $this->facility_id)
            ->where('reference_type', 'payment')->where('reference_id', $this->id)
            ->where(fn ($q) => $q->where('description', 'like', 'نقدية - دفعة%')
                ->orWhere('description', 'like', 'دفعة مستلمة%')
                ->orWhere('description', 'like', 'رسوم معالجة%'));
    }

    /**
     * Mirror every line the payment posted, dated today, on the same accounts — so the bank
     * account, the receivable and the bank reconciliation all see the money leave again.
     */
    public function reverseAccountingEntries(?string $reason = null)
    {
        $reason = $reason ?: __('استرداد دفعة');
        \App\Services\JournalService::batch(fn () => $this->ownEntries()->where('is_reversed', false)->get()->each(function (AccountingEntry $e) use ($reason) {
            AccountingEntry::create([
                'entry_type' => $e->entry_type === 'debit' ? 'credit' : 'debit',
                'account_id' => $e->account_id,
                'account_type' => $e->account_type,
                'amount' => $e->amount,
                'description' => $reason . ' — ' . $e->description,
                'contract_id' => $e->contract_id,
                'facility_id' => $e->facility_id,
                'reference_type' => 'payment_reversal',
                'reference_id' => $this->id,
                'entry_date' => now()->toDateString(),
            ]);
            $e->account?->updateBalance($e->amount, $e->entry_type === 'debit' ? 'credit' : 'debit');
            $e->forceFill(['is_reversed' => true, 'reversed_by' => \Illuminate\Support\Facades\Auth::id(), 'reversed_at' => now(), 'reversal_reason' => $reason])->saveQuietly();
        }), ['reference_type' => 'payment_reversal', 'reference_id' => $this->id, 'description' => $reason]);
    }

    /**
     * Get net amount after fees and discounts
     */
    public function getNetAmount()
    {
        return $this->amount + $this->processing_fee + $this->late_fee_paid - $this->discount_applied;
    }

    /**
     * Get formatted payment details
     */
    public function getFormattedDetails()
    {
        return [
            'reference' => $this->reference_number,
            'amount' => $this->formatted_amount,
            'method' => $this->payment_method,
            'date' => $this->payment_date->format('Y-m-d'),
            'status' => $this->status,
            'installment' => $this->installment_number ? "قسط رقم {$this->installment_number}" : null,
        ];
    }

    /**
     * Check if payment is for installment
     */
    public function isInstallmentPayment()
    {
        return $this->installment_number !== null;
    }

    /**
     * Get payment method display name
     */
    public function getPaymentMethodDisplayName()
    {
        $methods = [
            'cash' => __('نقدا'),
            'bank_transfer' => __('تحويل بنكي'),
            'credit_card' => __('بطاقة ائتمان'),
            'check' => __('شيك'),
            'online' => __('دفع إلكتروني'),
        ];

        return $methods[$this->payment_method] ?? $this->payment_method;
    }

    /**
     * Generate payment reference
     */
    public function generatePaymentReference()
    {
        if (!$this->payment_reference) {
            $this->payment_reference = 'PAY-' . date('Ymd') . '-' . str_pad($this->id, 4, '0', STR_PAD_LEFT);
        }
        return $this;
    }

    /**
     * Update contract payment status
     */
    public function updateContractPaymentStatus()
    {
        if ($this->contract && $this->isConfirmed()) {
            $this->contract->markInstallmentAsPaid($this->installment_number, $this->amount);
        }
    }
}

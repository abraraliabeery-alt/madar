<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use \App\Models\Concerns\Auditable;
    use HasFactory, SoftDeletes, Concerns\GuardsClosedPeriods, Concerns\HasCustomFields;

    /** The invoice belongs to the period it was issued in. */
    public function periodDate()
    {
        return $this->created_at ?? now();
    }

    public function originalPeriodDate()
    {
        return $this->getOriginal('created_at');
    }

    public function lockedFields(): array
    {
        $fields = ['amount', 'tax_rate', 'tax_amount', 'net_amount', 'discount_amount', 'installment_amount', 'late_fee_amount', 'invoice_type', 'contract_id', 'facility_id', 'created_at'];
        if ($this->isDirty('status') && $this->status === 'cancelled') {
            $fields[] = 'status';
        }

        return $fields;
    }

    public const KIND_STANDARD = 'standard';
    public const KIND_SIMPLIFIED = 'simplified';

    /**
     * ZATCA: a buyer VAT number makes it a standard (B2B) tax invoice; without one
     * the invoice is simplified unless the user explicitly chose standard
     * (a business buyer that is not VAT-registered).
     */
    public static function resolveKind(?string $requested, ?string $buyerVat): string
    {
        if (filled($buyerVat)) {
            return self::KIND_STANDARD;
        }

        return $requested === self::KIND_STANDARD ? self::KIND_STANDARD : self::KIND_SIMPLIFIED;
    }

    public function isStandardTaxInvoice(): bool
    {
        return $this->invoice_kind === self::KIND_STANDARD;
    }

    /** Title printed on the invoice as ZATCA requires. */
    public function taxInvoiceTitle(): string
    {
        return $this->isStandardTaxInvoice() ? __('فاتورة ضريبية') : __('فاتورة ضريبية مبسطة');
    }

    /** Buyer name for the invoice: the entered one, else the contract client. */
    public function buyerDisplayName(): ?string
    {
        return $this->buyer_name ?: ($this->contract?->facilityClient?->name ?? $this->contract?->user?->name ?? null);
    }

    /**
     * Buyer details for an invoice issued from a contract (advance, payment certificate): the client of the company's
     * client registry. A client with a VAT number makes it a standard tax invoice (see resolveKind).
     */
    public static function buyerFromContract(?Contract $contract): array
    {
        $client = $contract?->facilityClient;
        if (!$client) {
            return [];
        }

        return array_filter([
            'buyer_name' => $client->name,
            'buyer_vat_number' => $client->tax_number,
            'buyer_cr_number' => $client->commercial_register_number,
            'buyer_address' => $client->address,
        ], fn ($v) => filled($v));
    }

    protected static function booted(): void
    {
        // Keep the invoice kind consistent with the buyer VAT number on every save
        static::saving(function (Invoice $invoice) {
            if (!$invoice->invoice_kind || $invoice->isDirty(['invoice_kind', 'buyer_vat_number'])) {
                $invoice->invoice_kind = self::resolveKind($invoice->invoice_kind, $invoice->buyer_vat_number);
            }
        });

        // invoice_number is required by the table but the final number uses the id,
        // so store a unique placeholder on insert and replace it right after.
        static::creating(function (Invoice $invoice) {
            if (blank($invoice->invoice_number)) {
                $invoice->invoice_number = 'TMP-' . \Illuminate\Support\Str::uuid();
            }
            if (!$invoice->client_id && $invoice->contract_id) {
                $invoice->client_id = Contract::whereKey($invoice->contract_id)->value('client_id');
            }
        });

        // Issuing a draft (draft -> sent/paid…) is the moment it becomes revenue: post it then
        static::updated(function (Invoice $invoice) {
            if ($invoice->wasChanged('status') && $invoice->getOriginal('status') === 'draft'
                && !in_array($invoice->status, ['draft', 'cancelled'], true)
                && $invoice->invoice_type !== \App\Services\FinancialStatsService::PURCHASE_TYPE) {
                $invoice->createAccountingEntries();
            }
        });

        static::created(function (Invoice $invoice) {
            if (str_starts_with((string) $invoice->invoice_number, 'TMP-')) {
                $invoice->invoice_number = null;
                $invoice->generateInvoiceNumber()->saveQuietly();
            }
        });
    }

    protected $fillable = [
        'tax_category', // standard | zero_rated | exempt | out_of_scope
        'invoice_kind', // standard (B2B tax invoice) | simplified (B2C)
        'client_id', // سجل عملاء المنشأة (buyer_* تبقى لقطة على المستند)
        'buyer_name', // اسم المشتري
        'buyer_vat_number', // الرقم الضريبي للمشتري
        'buyer_cr_number', // السجل التجاري للمشتري
        'buyer_address', // عنوان المشتري
        'contract_id',
        'invoice_number',
        'invoice_type', // 'rent', 'sale', 'deposit', 'commission', 'refund'
        'amount',
        'due_date',
        'paid_amount',
        'remaining_amount',
        'status', // 'draft', 'sent', 'paid', 'overdue', 'cancelled'
        'payment_terms',
        'notes',
        'facility_id',
        'created_by',
        'installment_number', // رقم القسط
        'installment_amount', // مبلغ القسط
        'late_fee_amount', // رسوم التأخير
        'discount_amount', // مبلغ الخصم
        'tax_rate', // نسبة الضريبة
        'tax_amount', // مبلغ الضريبة
        'net_amount', // المبلغ الصافي
        'payment_url', // رابط الدفع الإلكتروني
        'gateway_invoice_id', // معرف الفاتورة عند بوابة الدفع
        'zatca_uuid', // معرف الفاتورة لدى مزود الفوترة الإلكترونية
        'zatca_qr', // رمز QR للفاتورة الإلكترونية
        'zatca_status', // حالة التوثيق لدى زاتكا
        'payment_terms_days', // مدة السداد بالأيام
        'reminder_sent', // تم إرسال التذكير
        'reminder_count', // عدد التذكيرات
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'due_date' => 'date',
        'installment_amount' => 'decimal:2',
        'late_fee_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:4',
        'tax_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'payment_terms_days' => 'integer',
        'reminder_sent' => 'boolean',
        'reminder_count' => 'integer',
        'installment_number' => 'integer',
    ];

    // العلاقات
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function translations()
    {
        return $this->hasMany(InvoiceTranslation::class);
    }

    // Polymorphic relationship for statuses
    public function statuses()
    {
        return $this->morphToMany(Status::class, 'statusable', 'statusables');
    }

    // Accessor to get the current status
    public function getStatusAttribute($value)
    {
        // The status column is the source of truth (scopes, services and views compare the string);
        // statuses() only keeps optional history rows. Returning the column avoids a query per access.
        return $value;
    }

    // Scopes
    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue');
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['draft', 'sent']);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('invoice_type', $type);
    }

    // Accessors
    public function getFormattedAmountAttribute()
    {
        return number_format($this->amount, 2) . __(' ريال');
    }

    public function getFormattedPaidAmountAttribute()
    {
        return number_format($this->paid_amount, 2) . __(' ريال');
    }

    public function getFormattedRemainingAmountAttribute()
    {
        return number_format($this->remaining_amount, 2) . __(' ريال');
    }

    // Methods
    public function calculateRemainingAmount()
    {
        // What the client owes is the full invoice total (incl. VAT, late fees, minus discount)
        $this->remaining_amount = max(0, $this->getPayableTotal() - (float) $this->paid_amount);
        return $this;
    }

    /** Total the client has to pay: net_amount when computed, otherwise the base amount. */
    public function getPayableTotal(): float
    {
        return (float) ($this->net_amount ?? $this->amount);
    }

    public function isPaid()
    {
        return $this->status === 'paid' || $this->remaining_amount <= 0;
    }

    public function isOverdue()
    {
        return $this->status === 'overdue' || 
               ($this->due_date && now()->toDateString() > $this->due_date && !$this->isPaid());
    }

    public function markAsPaid()
    {
        $this->status = 'paid';
        $this->remaining_amount = 0;
        $this->save();
    }

    public function markAsOverdue()
    {
        $this->status = 'overdue';
        $this->save();
    }

    /**
     * Get translation for specific locale
     */
    public function getTranslation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        return $this->translations()->where('locale', $locale)->first();
    }

    /**
     * Get notes for specific locale
     */
    public function getTranslatedNotes($locale = null)
    {
        $translation = $this->getTranslation($locale);
        return $translation ? $translation->notes : $this->notes;
    }

    /**
     * Calculate tax amount
     */
    public function calculateTaxAmount()
    {
        if ($this->tax_rate) {
            $this->tax_amount = $this->amount * $this->tax_rate;
        }
        return $this;
    }

    /**
     * Calculate net amount
     */
    public function calculateNetAmount()
    {
        $this->net_amount = $this->amount + $this->tax_amount + $this->late_fee_amount - $this->discount_amount;
        return $this;
    }

    /**
     * Calculate late fees
     */
    public function calculateLateFees()
    {
        if ($this->isOverdue()) {
            $daysLate = (int) $this->due_date->copy()->startOfDay()->diffInDays(today());
            $this->late_fee_amount = $this->amount * 0.01 * $daysLate; // 1% per day
        }
        return $this;
    }

    /** The invoice type in the user's language (never the stored code). */
    public static function typeLabels(): array
    {
        return [
            'rent' => __('إيجار'), 'sale' => __('بيع'), 'deposit' => __('عربون'), 'commission' => __('عمولة'),
            'refund' => __('استرداد'), 'purchase' => __('فاتورة مورد'), 'progress_claim' => __('مستخلص إنجاز'),
            'down_payment' => __('دفعة مقدمة'), 'retention' => __('محتجزات'), 'variation' => __('أمر تغيير'),
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        if ($this->invoice_type === 'deposit' && $this->contract?->contract_type === 'rent') {
            return __('تأمين مستأجر');
        }

        return self::typeLabels()[$this->invoice_type] ?? __('فاتورة');
    }

    /**
     * Generate invoice number
     */
    public function generateInvoiceNumber()
    {
        if (!$this->invoice_number) {
            $prefix = [
                'progress_claim' => 'PC',
                'purchase' => 'PUR',
                'down_payment' => 'DP',
                'retention' => 'RET',
                'variation' => 'VO',
                'commission' => 'COM',
                'deposit' => 'DEP',
                'refund' => 'REF',
            ][$this->invoice_type] ?? strtoupper((string) ($this->invoice_type ?: 'INV'));
            // The company's own sequence (PC-2026-0001…), not the platform-wide row id
            $this->invoice_number = $this->facility_id
                ? \App\Support\DocumentNumber::next((int) $this->facility_id, 'invoices', 'invoice_number', $prefix)
                : $prefix . '-' . date('Ymd') . '-' . str_pad($this->id, 4, '0', STR_PAD_LEFT);
        }
        return $this;
    }

    /** Taxable value actually charged: total payable minus VAT (amount − discount + late fees). */
    public function netOfTax(): float
    {
        return round((float) ($this->net_amount ?? $this->amount) - (float) $this->tax_amount, 2);
    }

    public function hasAccountingEntries(): bool
    {
        return AccountingEntry::where('reference_type', 'invoice')->where('reference_id', $this->id)->exists();
    }

    /** Cancelled through cancel(), i.e. its postings were reversed by a credit note. */
    public function wasCancelledWithCreditNote(): bool
    {
        return AccountingEntry::where('facility_id', $this->facility_id)->where('reference_type', 'invoice_cancel')->where('reference_id', $this->id)->exists();
    }

    /**
     * Cancel an issued invoice the way an accountant would: a credit note dated today that
     * mirrors every line the invoice posted (revenue, receivable, VAT; for a certificate also
     * the retention), so the original period — possibly closed or already in a filed VAT
     * return — stays untouched and the reversal lands in the current period.
     * Refused while money received on it is still standing: refund or bounce that first.
     */
    public function cancel(?string $reason = null): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($reason, &$cancelledNow) {
            $invoice = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status === 'cancelled') {
                return;
            }
            if ((float) $invoice->paid_amount > 0.004) {
                throw new \DomainException(__('على الفاتورة دفعات مستلمة') . ' (' . number_format((float) $invoice->paid_amount, 2) . '). ' . __('استرد الدفعات أو سجلها كمرتجعة أولا، ثم ألغ الفاتورة.'));
            }

            // An advance already recovered through certificates can't be cancelled from under them
            if ($invoice->invoice_type === 'down_payment' && $invoice->contract_id) {
                $svc = app(\App\Services\ContractingService::class);
                $status = $svc->advanceStatus($invoice->contract);
                $after = $status['invoiced'] - $invoice->netOfTax();
                if ($status['recovered'] + $status['pending'] > $after + 0.004) {
                    throw new \DomainException(__('الدفعة المقدمة مستردة جزئيا في المستخلصات') . ' (' . number_format($status['recovered'] + $status['pending'], 2) . '). ' . __('ألغ فواتير تلك المستخلصات أو احذف مسوداتها أولا.'));
                }
            }

            $label = __('إشعار دائن — إلغاء فاتورة') . ' ' . $invoice->invoice_number . ($reason ? ' — ' . $reason : '');
            $certificates = PaymentCertificate::where('invoice_id', $invoice->id)->where('facility_id', $invoice->facility_id)->get();
            $entries = AccountingEntry::where('facility_id', $invoice->facility_id)->where('is_reversed', false)
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('reference_type', 'invoice')->where('reference_id', $invoice->id))
                    ->orWhere(fn ($w) => $w->where('reference_type', 'payment_certificate')->whereIn('reference_id', $certificates->pluck('id'))))
                ->get();
            \App\Services\JournalService::batch(fn () => $entries->each(function ($e) use ($label, $invoice) {
                AccountingEntry::create([
                    'entry_type' => $e->entry_type === 'debit' ? 'credit' : 'debit',
                    'account_id' => $e->account_id,
                    'account_type' => $e->account_type,
                    'amount' => $e->amount,
                    'description' => $label . ' — ' . $e->description,
                    'contract_id' => $e->contract_id,
                    'facility_id' => $e->facility_id,
                    'reference_type' => 'invoice_cancel',
                    'reference_id' => $invoice->id,
                    'entry_date' => now()->toDateString(),
                ]);
                $e->account?->updateBalance($e->amount, $e->entry_type === 'debit' ? 'credit' : 'debit');
                $e->forceFill(['is_reversed' => true, 'reversed_by' => \Illuminate\Support\Facades\Auth::id(), 'reversed_at' => now(), 'reversal_reason' => $label])->saveQuietly();
            }), ['reference_type' => 'invoice_cancel', 'reference_id' => $invoice->id, 'description' => $label]);

            // A cancelled certificate invoice reopens its certificate, so the work can be certified again
            foreach ($certificates as $cert) {
                $cert->forceFill(['status' => 'draft', 'approved_at' => null, 'invoice_id' => null])->saveQuietly();
            }

            // The reversal carries the period; the invoice's own (maybe closed-period) row only changes status
            $invoice->forceFill(['status' => 'cancelled', 'remaining_amount' => 0])->saveQuietly();
            $this->setRawAttributes($invoice->getAttributes(), true);
            $cancelledNow = true;
        });
        if (!empty($cancelledNow)) {
            \App\Events\InvoiceCancelled::dispatch($this, $reason); // integration webhooks listen to this
        }
    }

    /**
     * Create accounting entries for this invoice
     */
    public function createAccountingEntries()
    {
        // One balanced journal per invoice (refused if debit ≠ credit)
        return \App\Services\JournalService::batch(fn () => $this->postLedgerLines(), ['reference_type' => 'invoice', 'reference_id' => $this->id, 'description' => __('فاتورة') . ' ' . $this->invoice_number]);
    }

    private function postLedgerLines()
    {
        // Post once only, and never for a draft or cancelled invoice (a draft is not revenue yet)
        if (in_array($this->status, ['draft', 'cancelled'], true) || $this->hasAccountingEntries()) {
            return;
        }

        if ($this->invoice_type === 'refund') {
            // A refund/credit note reduces revenue, the client's balance and output VAT — the mirror of a sale
            $revenueCode = \App\Support\ContractingLedger::isContractor((int) $this->facility_id) ? \App\Support\ContractingLedger::code((int) $this->facility_id, 'revenue') : '4100';
            AccountingEntry::postToAccount($revenueCode, 'debit', $this->netOfTax(), "إشعار دائن/استرداد - {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
            if ($this->tax_amount > 0) {
                AccountingEntry::postToAccount('2110', 'debit', $this->tax_amount, "عكس ضريبة مخرجات - {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
            }
            AccountingEntry::postToAccount('1300', 'credit', $this->net_amount ?? $this->amount, "تخفيض ذمم العميل - {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
            return;
        }

        if ($this->invoice_type === 'retention') {
            // The retention was booked as revenue when each certificate was approved; releasing it only
            // turns the "retention held by client" asset into an ordinary receivable.
            ChartOfAccount::ensure($this->facility_id, '1310', 'ضمان محتجز لدى العملاء', 'Retention receivable', 'asset', 'current_asset', 'debit');
            AccountingEntry::postToAccount('1310', 'credit', $this->amount, "إفراج ضمان - فاتورة {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
        } elseif ($this->invoice_type === 'down_payment' && (!$this->contract || blank($this->contract->payment_frequency))) {
            // An advance payment is not earned yet: it is owed back to the client in work, so it sits in
            // "advances from clients" and turns into revenue as each certificate recovers part of it.
            // (A contract on a fixed instalment plan bills the rest without the advance, so there it stays revenue.)
            AccountingEntry::postToAccount(\App\Support\ContractingLedger::advanceAccount((int) $this->facility_id), 'credit', $this->netOfTax(), "دفعة مقدمة - فاتورة {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
        } elseif ($this->invoice_type === 'deposit' && $this->contract?->contract_type === 'rent') {
            // A tenant's security deposit is returned at the end of the lease: a liability, never revenue
            ChartOfAccount::ensure((int) $this->facility_id, '2175', 'تأمينات المستأجرين المستردة', 'Tenant security deposits', 'liability', 'current_liability', 'credit');
            AccountingEntry::postToAccount('2175', 'credit', $this->netOfTax(), "تأمين مستأجر - فاتورة {$this->invoice_number}", $this->facility_id, 'invoice', $this->id, $this->contract_id);
        } else
        // إيراد (بدون الضريبة)
        AccountingEntry::createRevenueEntry(
            // net of VAT, after discount and late fees — so the entry balances against the receivable
            $this->netOfTax(),
            "فاتورة {$this->type_label} - {$this->invoice_number}",
            $this->contract_id,
            $this->facility_id,
            'invoice',
            $this->id,
            // Rent is rental income; a contractor's work is "contract revenue", not sales
            $this->invoice_type === 'rent'
                ? ChartOfAccount::ensure((int) $this->facility_id, '4200', 'إيرادات الإيجار', 'Rental income', 'revenue', 'operating_revenue', 'credit')->id
                : (\App\Support\ContractingLedger::isContractor((int) $this->facility_id) ? \App\Support\ContractingLedger::accountId((int) $this->facility_id, 'revenue') : null)
        );

        // ذمم على العميل (شاملة الضريبة — المستحق على العميل هو الصافي)
        AccountingEntry::createReceivableEntry(
            $this->net_amount ?? $this->amount,
            "ذمم العميل - فاتورة {$this->invoice_number}",
            $this->contract_id,
            $this->facility_id,
            'invoice',
            $this->id
        );

        // ضريبة مخرجات مستحقة
        if ($this->tax_amount > 0) {
            AccountingEntry::postToAccount(
                '2110',
                'credit',
                $this->tax_amount,
                "ضريبة مخرجات - فاتورة {$this->invoice_number}",
                $this->facility_id,
                'invoice',
                $this->id,
                $this->contract_id
            );
        }

        // إذا كان هناك عمولة
        if ($this->contract && $this->contract->commission_amount > 0) {
            AccountingEntry::createCommissionEntry(
                $this->contract->commission_amount,
                "عمولة المنصة - فاتورة {$this->invoice_number}",
                $this->contract_id,
                $this->facility_id,
                'invoice',
                $this->id
            );
        }
    }

    /**
     * Update accounting entries when payment is received
     */
    public function updateAccountingEntriesOnPayment($paymentAmount)
    {
        // تقليل الذمم
        AccountingEntry::createReceivableEntry(
            -$paymentAmount,
            "دفعة مستلمة - فاتورة {$this->invoice_number}",
            $this->contract_id,
            $this->facility_id,
            'payment',
            $this->id
        );

        // إضافة النقدية
        AccountingEntry::create([
            'entry_type' => 'debit',
            'account_type' => 'cash',
            'amount' => $paymentAmount,
            'description' => "نقدية - دفعة فاتورة {$this->invoice_number}",
            'contract_id' => $this->contract_id,
            'facility_id' => $this->facility_id,
            'reference_type' => 'payment',
            'reference_id' => $this->id,
            'entry_date' => now()->toDateString(),
        ]);
    }

    /**
     * Send payment reminder
     */
    public function sendPaymentReminder()
    {
        if (!$this->isOverdue() || $this->isPaid()) {
            return false;
        }

        // إرسال التذكير (يمكن تطوير هذا لاحقا)
        $this->reminder_sent = true;
        $this->reminder_count = $this->reminder_count + 1;
        $this->save();

        return true;
    }

    /**
     * Get formatted invoice details
     */
    public function getFormattedDetails()
    {
        return [
            'invoice_number' => $this->invoice_number,
            'amount' => $this->formatted_amount,
            'due_date' => $this->due_date->format('Y-m-d'),
            'status' => $this->status,
            'installment' => $this->installment_number ? "قسط رقم {$this->installment_number}" : null,
            'late_fees' => $this->late_fee_amount > 0 ? $this->late_fee_amount : null,
        ];
    }

    /**
     * Check if invoice needs reminder
     */
    public function needsReminder()
    {
        return $this->isOverdue() && 
               !$this->isPaid() && 
               $this->reminder_count < 3;
    }

    /**
     * Get days until due
     */
    public function getDaysUntilDue()
    {
        if (!$this->due_date) {
            return null;
        }
        
        return (int) today()->diffInDays($this->due_date->copy()->startOfDay(), false);
    }
}

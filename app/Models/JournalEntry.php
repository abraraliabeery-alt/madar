<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * رأس القيد: groups the ledger lines of one posting under a gap-free number per company and year.
 * A draft keeps its lines in draft_lines and touches the ledger only when posted.
 */
class JournalEntry extends Model
{
    use \App\Models\Concerns\Auditable, \App\Models\Concerns\TranslatesFields;

    public const SOURCES = ['manual', 'system', 'auto', 'backfill', 'closing', 'opening'];

    protected $fillable = [
        'facility_id', 'number', 'year', 'seq', 'entry_date', 'description', 'reference_type', 'reference_id',
        'source', 'status', 'cost_center_id', 'total_debit', 'total_credit', 'draft_lines',
        'reversal_of_id', 'reversed_by_id', 'counterpart_facility_id', 'counterpart_journal_id', 'created_by', 'posted_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'draft_lines' => 'array',
        'posted_at' => 'datetime',
    ];

    public static function statusLabels(): array
    {
        return ['draft' => __('مسودة'), 'posted' => __('مرحل'), 'reversed' => __('معكوس')];
    }

    public static function sourceLabels(): array
    {
        return [
            'manual' => __('قيد يدوي'), 'system' => __('قيد آلي'), 'auto' => __('قيد آلي'), 'backfill' => __('قيد سابق'),
            'closing' => __('قيد إقفال'), 'opening' => __('أرصدة افتتاحية'),
            'real_estate' => __('قيد آلي'), 'workspace' => __('قيد آلي'),
        ];
    }

    /** Readable name of the document an entry came from; an unknown type shows nothing rather than a code. */
    public static function referenceLabel(?string $type): string
    {
        $labels = [
            'contract' => __('عقد'), 'invoice' => __('فاتورة'), 'invoice_cancel' => __('إلغاء فاتورة'),
            'payment' => __('دفعة'), 'payment_reversal' => __('إرجاع دفعة'), 'voucher' => __('سند'),
            'bank_reconciliation' => __('تسوية بنكية'), 'payment_certificate' => __('مستخلص'), 'payroll' => __('مسير رواتب'),
            're_cost' => __('تكلفة مشروع تطوير'), 're_escrow_withdrawal' => __('سحب من حساب الضمان'),
            're_project' => __('مشروع تطوير'), 're_sale' => __('بيع وحدة'), 'manual' => __('قيد يدوي'),
        ];

        return $type ? ($labels[$type] ?? '') : '';
    }

    public function lines()
    {
        return $this->hasMany(AccountingEntry::class, 'journal_entry_id');
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversalOf()
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy()
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function isBalanced(): bool
    {
        return abs((float) $this->total_debit - (float) $this->total_credit) < 0.01;
    }

    public function translations()
    {
        return $this->hasMany(JournalEntryTranslation::class);
    }
}

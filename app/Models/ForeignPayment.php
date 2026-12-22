<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** دفعة لغير مقيم أو استيراد: ضريبة الاستقطاع وضريبة القيمة المضافة على الاستيراد. */
class ForeignPayment extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'payment_date', 'payee_name', 'payee_country', 'reference', 'payment_type', 'gross_amount',
        'wht_rate', 'wht_amount', 'net_paid', 'vat_treatment', 'vat_base', 'vat_amount', 'expense_account_id',
        'paid_from_account_id', 'cost_center_id', 'journal_entry_id', 'wht_settlement_journal_id', 'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'gross_amount' => 'decimal:2',
        'wht_rate' => 'decimal:4',
        'wht_amount' => 'decimal:2',
        'net_paid' => 'decimal:2',
        'vat_base' => 'decimal:2',
        'vat_amount' => 'decimal:2',
    ];

    public function journal()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function expenseAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'expense_account_id');
    }

    public function paidFrom()
    {
        return $this->belongsTo(ChartOfAccount::class, 'paid_from_account_id');
    }
}

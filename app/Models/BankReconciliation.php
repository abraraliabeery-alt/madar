<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تسوية بنكية: مطابقة رصيد كشف البنك مع رصيد الدفاتر لحساب بنك/صندوق. */
class BankReconciliation extends Model
{
    protected $fillable = ['facility_id', 'account_id', 'statement_date', 'statement_balance', 'book_balance', 'cleared_balance', 'status', 'completed_at', 'created_by'];

    protected $casts = [
        'statement_date' => 'date',
        'statement_balance' => 'decimal:2',
        'book_balance' => 'decimal:2',
        'cleared_balance' => 'decimal:2',
        'completed_at' => 'datetime',
    ];

    public function account()
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function entries()
    {
        return $this->hasMany(AccountingEntry::class, 'bank_reconciliation_id');
    }

    public function getDifferenceAttribute(): float
    {
        return round((float) $this->statement_balance - (float) $this->cleared_balance, 2);
    }
}

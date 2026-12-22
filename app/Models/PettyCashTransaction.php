<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** Top-up, expense or return of a petty cash fund. */
class PettyCashTransaction extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'petty_cash_transactions';

    protected $fillable = ['facility_id', 'petty_cash_fund_id', 'type', 'transaction_date', 'amount', 'vat_amount', 'cost_type', 'product_id', 'boq_item_id', 'receipt_number', 'supplier_name', 'paid_from', 'status', 'approved_by', 'approved_at', 'project_cost_entry_id', 'created_by'];

    protected $casts = ['transaction_date' => 'date', 'amount' => 'decimal:2', 'vat_amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(PettyCashTransactionTranslation::class);
    }

    public function fund()
    {
        return $this->belongsTo(PettyCashFund::class, 'petty_cash_fund_id');
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

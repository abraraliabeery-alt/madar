<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** سند قبض أو صرف برقم تسلسلي بدون فجوات لكل منشأة ونوع وسنة. */
class Voucher extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    public const METHODS = ['cash', 'bank_transfer', 'check', 'card'];

    protected $fillable = ['facility_id', 'kind', 'year', 'seq', 'number', 'voucher_date', 'amount', 'method', 'reference', 'cash_account_id', 'counter_account_id', 'payment_id', 'invoice_id', 'product_id', 'status', 'voided_at', 'created_by'];

    protected $casts = ['voucher_date' => 'date', 'amount' => 'decimal:2', 'voided_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(VoucherTranslation::class);
    }

    public function cashAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'cash_account_id');
    }

    public function counterAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'counter_account_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

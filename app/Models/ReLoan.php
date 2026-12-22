<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** قرض تمويل مشروع: استحقاق الفائدة ورسملتها وفق IAS 23. */
class ReLoan extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'product_id', 'lender', 'reference', 'loan_type', 'principal', 'outstanding', 'annual_rate', 'start_date', 'term_months', 'capitalise', 'status', 'journal_entry_id', 'created_by'];

    protected $casts = ['start_date' => 'date', 'principal' => 'decimal:2', 'outstanding' => 'decimal:2', 'annual_rate' => 'decimal:3', 'capitalise' => 'boolean'];

    public function project()
    {
        return $this->belongsTo(ReProject::class, 'product_id', 'product_id');
    }

    public function accruals()
    {
        return $this->hasMany(ReLoanAccrual::class);
    }

    public function payments()
    {
        return $this->hasMany(ReLoanPayment::class);
    }
}

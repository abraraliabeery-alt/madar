<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** فائدة شهرية مستحقة على قرض. */
class ReLoanAccrual extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['re_loan_id', 'period', 'interest', 'capitalised', 'journal_entry_id'];

    protected $casts = ['interest' => 'decimal:2', 'capitalised' => 'boolean'];

}

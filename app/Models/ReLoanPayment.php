<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** سداد قسط قرض (أصل وفائدة). */
class ReLoanPayment extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['re_loan_id', 'payment_date', 'principal', 'interest', 'journal_entry_id'];

    protected $casts = ['payment_date' => 'date', 'principal' => 'decimal:2', 'interest' => 'decimal:2'];

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PettyCashTransactionTranslation extends Model
{
    protected $table = 'petty_cash_transaction_translations';

    protected $fillable = ['petty_cash_transaction_id', 'locale', 'description'];
}

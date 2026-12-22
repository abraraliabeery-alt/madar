<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PettyCashFundTranslation extends Model
{
    protected $table = 'petty_cash_fund_translations';

    protected $fillable = ['petty_cash_fund_id', 'locale', 'name'];
}

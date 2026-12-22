<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankGuaranteeTranslation extends Model
{
    protected $fillable = ['bank_guarantee_id', 'locale', 'bank_name', 'beneficiary', 'subject', 'notes'];
}

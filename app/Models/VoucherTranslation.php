<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoucherTranslation extends Model
{
    protected $fillable = ['voucher_id', 'locale', 'party_name', 'description'];
}

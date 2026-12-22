<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VariationOrderTranslation extends Model
{
    protected $fillable = ['variation_order_id', 'locale', 'title', 'reason'];
}

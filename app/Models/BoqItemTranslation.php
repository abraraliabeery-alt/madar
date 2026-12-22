<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoqItemTranslation extends Model
{
    protected $fillable = ['boq_item_id', 'locale', 'description'];
}

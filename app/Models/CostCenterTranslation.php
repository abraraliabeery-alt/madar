<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CostCenterTranslation extends Model
{
    protected $fillable = ['cost_center_id', 'locale', 'name'];
}

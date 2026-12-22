<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionTranslation extends Model
{
    protected $table = 'inspection_translations';

    protected $fillable = ['inspection_id', 'locale', 'notes'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionTemplateTranslation extends Model
{
    protected $table = 'inspection_template_translations';

    protected $fillable = ['inspection_template_id', 'locale', 'name'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionTemplateItemTranslation extends Model
{
    protected $table = 'inspection_template_item_translations';

    protected $fillable = ['inspection_template_item_id', 'locale', 'text'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Answer to one check of an inspection. */
class InspectionAnswer extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'inspection_answers';

    protected $fillable = ['inspection_id', 'inspection_template_item_id', 'answer'];

    public function item()
    {
        return $this->belongsTo(InspectionTemplateItem::class, 'inspection_template_item_id');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A checklist filled in on site. */
class Inspection extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'inspections';

    protected $fillable = ['facility_id', 'product_id', 'inspection_template_id', 'boq_item_id', 'inspection_date', 'result', 'score', 'inspector_id'];

    protected $casts = ['inspection_date' => 'date'];

    public function translations()
    {
        return $this->hasMany(InspectionTranslation::class);
    }

    public function template()
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
    }

    public function answers()
    {
        return $this->hasMany(InspectionAnswer::class);
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }
}

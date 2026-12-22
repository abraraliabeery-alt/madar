<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A quality or safety checklist (قائمة فحص). */
class InspectionTemplate extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'inspection_templates';

    protected $fillable = ['facility_id', 'kind', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function translations()
    {
        return $this->hasMany(InspectionTemplateTranslation::class);
    }

    public function items()
    {
        return $this->hasMany(InspectionTemplateItem::class)->orderBy('sort')->orderBy('id');
    }
}

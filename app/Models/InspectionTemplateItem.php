<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** One check of a checklist. */
class InspectionTemplateItem extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'inspection_template_items';

    protected $fillable = ['inspection_template_id', 'sort'];

    public function translations()
    {
        return $this->hasMany(InspectionTemplateItemTranslation::class);
    }
}

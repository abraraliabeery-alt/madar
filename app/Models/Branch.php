<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A branch of the company (فرع), e.g. Riyadh, Jeddah. Cost centres belong to a branch. */
class Branch extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $fillable = ['facility_id', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function translations()
    {
        return $this->hasMany(BranchTranslation::class);
    }

    public function costCenters()
    {
        return $this->hasMany(CostCenter::class);
    }
}

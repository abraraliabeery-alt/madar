<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/**
 * Cost centre (مركز تكلفة): every project gets its own automatically; departments
 * (head office, workshop, equipment yard…) are added by the company.
 */
class CostCenter extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $fillable = ['facility_id', 'branch_id', 'product_id', 'code', 'type', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function translations()
    {
        return $this->hasMany(CostCenterTranslation::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function getLabelAttribute(): string
    {
        $name = $this->type === 'project' && $this->product_id
            ? ($this->project?->title ?: $this->tr('name'))
            : $this->tr('name');

        return $this->code . ' — ' . ($name ?? '');
    }
}

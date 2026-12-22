<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** فئة أصول ثابتة: العمر الإنتاجي الافتراضي وطريقة الإهلاك وحساباتها. */
class AssetCategory extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $fillable = ['facility_id', 'code', 'useful_life_months', 'method', 'declining_factor', 'residual_percent', 'cost_account', 'accumulated_account', 'expense_account', 'is_active'];

    protected $casts = ['declining_factor' => 'decimal:2', 'residual_percent' => 'decimal:2', 'is_active' => 'boolean'];

    public function translations()
    {
        return $this->hasMany(AssetCategoryTranslation::class);
    }

    public function assets()
    {
        return $this->hasMany(FixedAsset::class);
    }
}

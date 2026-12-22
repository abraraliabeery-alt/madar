<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A store: the main warehouse or a site store of a project. */
class Warehouse extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'warehouses';

    protected $fillable = ['facility_id', 'code', 'product_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function translations()
    {
        return $this->hasMany(WarehouseTranslation::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A production recipe (BOM): what materials one unit of a finished item consumes.
 * Work order items point here; issuing "per recipe" turns produced units into
 * material issues through the normal stock/cost path.
 */
class ProductionRecipe extends Model
{
    use Concerns\Auditable;

    protected $fillable = ['facility_id', 'name', 'unit', 'notes'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function items()
    {
        return $this->hasMany(ProductionRecipeItem::class)->orderBy('sort')->orderBy('id');
    }

    /** Estimated material cost of one finished unit at current stock prices. */
    public function estimatedUnitCost(): ?float
    {
        $total = 0.0;
        $priced = false;
        foreach ($this->items as $item) {
            $cost = \App\Services\WorkOrderService::averageStockCost($this->facility_id, $item->description, $item->unit);
            if ($cost !== null) {
                $total += (float) $item->quantity * $cost;
                $priced = true;
            }
        }

        return $priced ? round($total, 4) : null;
    }
    public function translations()
    {
        return $this->hasMany(ProductionRecipeTranslation::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderItem extends Model
{
    protected $fillable = ['work_order_id', 'recipe_id', 'description', 'unit', 'quantity', 'produced_qty', 'delivered_qty', 'sort'];

    protected $casts = ['quantity' => 'decimal:3', 'produced_qty' => 'decimal:3', 'delivered_qty' => 'decimal:3'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** The production recipe (BOM) this item is made with, when set. */
    public function recipe()
    {
        return $this->belongsTo(ProductionRecipe::class, 'recipe_id');
    }

    public function remaining(): float
    {
        return max(0.0, (float) $this->quantity - (float) $this->produced_qty);
    }

    /** produced minus what already left in delivery notes */
    public function remainingDeliverable(): float
    {
        return max(0.0, (float) $this->produced_qty - (float) $this->delivered_qty);
    }
}

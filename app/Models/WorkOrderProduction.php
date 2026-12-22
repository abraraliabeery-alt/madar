<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderProduction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['work_order_id', 'work_order_item_id', 'quantity', 'user_id', 'note'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function item()
    {
        return $this->belongsTo(WorkOrderItem::class, 'work_order_item_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

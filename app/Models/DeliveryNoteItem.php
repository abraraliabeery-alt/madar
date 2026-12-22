<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryNoteItem extends Model
{
    protected $fillable = ['delivery_note_id', 'work_order_item_id', 'description', 'unit', 'quantity', 'sort'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function deliveryNote()
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function workOrderItem()
    {
        return $this->belongsTo(WorkOrderItem::class);
    }
}

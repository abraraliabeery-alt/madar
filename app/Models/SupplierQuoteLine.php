<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierQuoteLine extends Model
{
    protected $fillable = ['supplier_quote_id', 'supplier_rfq_item_id', 'unit_price', 'total'];

    protected $casts = ['unit_price' => 'float', 'total' => 'float'];

    public function item()
    {
        return $this->belongsTo(SupplierRfqItem::class, 'supplier_rfq_item_id');
    }
}

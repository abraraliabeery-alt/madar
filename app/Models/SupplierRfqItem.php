<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierRfqItem extends Model
{
    protected $fillable = ['supplier_rfq_id', 'description', 'unit', 'quantity', 'sort'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function rfq()
    {
        return $this->belongsTo(SupplierRfq::class, 'supplier_rfq_id');
    }
}

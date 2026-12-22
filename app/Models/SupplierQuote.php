<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One supplier's priced answer to a request for quotation. */
class SupplierQuote extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['supplier_rfq_id', 'supplier_id', 'tax_rate', 'subtotal', 'tax_amount', 'total', 'delivery_days', 'valid_until', 'notes'];

    protected $casts = ['valid_until' => 'date', 'tax_rate' => 'float', 'subtotal' => 'float', 'tax_amount' => 'float', 'total' => 'float'];

    public function auditFacilityId(): ?int
    {
        return $this->rfq?->facility_id;
    }

    public function rfq()
    {
        return $this->belongsTo(SupplierRfq::class, 'supplier_rfq_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(SupplierQuoteLine::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierRfqTranslation extends Model
{
    protected $fillable = [
        'supplier_rfq_id',
        'locale',
        'title',
        'description',
    ];

    public function supplierRfq(): BelongsTo
    {
        return $this->belongsTo(SupplierRfq::class);
    }
}

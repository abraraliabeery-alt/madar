<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\HasCustomFields;

    protected $fillable = [
        'facility_id', 'supplier_facility_id', 'supplier_id', 'supplier_name', 'supplier_phone', 'product_id', 'reference',
        'status', 'currency', 'subtotal', 'tax_rate', 'tax_amount', 'total',
        'due_date', 'data',
    ];

    protected $casts = [
        'due_date' => 'date',
        'data' => 'array',
    ];

    /** Supplier shown on screens: the platform company, or the local supplier typed on the order. */
    public function getSupplierDisplayNameAttribute(): ?string
    {
        return $this->supplier?->name ?: ($this->localSupplier?->name ?: $this->supplier_name);
    }

    /** The supplier from the company's own register (supplier_name keeps the name as it was on the order). */
    public function localSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'supplier_facility_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(PurchaseOrderTranslation::class);
    }

    public function title(): ?string
    {
        $t = $this->translations->firstWhere('locale', app()->getLocale())
            ?? $this->translations->first();
        return $t?->title;
    }
}

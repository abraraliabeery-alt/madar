<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** One line of a project's bill of quantities (جدول الكميات). */
class BoqItem extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    public const UNITS = ['m3', 'm2', 'm', 'ton', 'kg', 'no', 'ls', 'day'];

    protected $fillable = ['facility_id', 'product_id', 'variation_order_id', 'code', 'unit', 'quantity', 'unit_rate', 'sort'];

    protected $casts = ['quantity' => 'decimal:3', 'unit_rate' => 'decimal:2'];

    public function translations()
    {
        return $this->hasMany(BoqItemTranslation::class);
    }

    public function variationOrder()
    {
        return $this->belongsTo(VariationOrder::class);
    }

    public function certificateItems()
    {
        return $this->hasMany(PaymentCertificateItem::class);
    }

    public function getTotalAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->unit_rate, 2);
    }

    /** Lines that count toward the contract: original lines + lines of approved variation orders. */
    public function scopeEffective($q)
    {
        return $q->where(fn ($w) => $w->whereNull('variation_order_id')
            ->orWhereHas('variationOrder', fn ($v) => $v->where('status', 'approved')));
    }
}

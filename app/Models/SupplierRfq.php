<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Request for quotation: the same item list sent to several suppliers, their quotes compared side by side. */
class SupplierRfq extends Model
{
    use \App\Models\Concerns\Auditable, Concerns\TranslatesFields;

    public const STATUSES = [
        'open' => 'مفتوح لاستقبال العروض',
        'awarded' => 'تمت الترسية',
        'cancelled' => 'ملغى',
    ];

    protected $fillable = ['facility_id', 'number', 'title', 'description', 'product_id', 'due_date', 'status', 'awarded_quote_id', 'purchase_order_id', 'created_by'];

    protected $casts = ['due_date' => 'date'];

    public function items()
    {
        return $this->hasMany(SupplierRfqItem::class)->orderBy('sort')->orderBy('id');
    }

    public function quotes()
    {
        return $this->hasMany(SupplierQuote::class);
    }

    public function awardedQuote()
    {
        return $this->belongsTo(SupplierQuote::class, 'awarded_quote_id');
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
    public function translations()
    {
        return $this->hasMany(SupplierRfqTranslation::class);
    }
}

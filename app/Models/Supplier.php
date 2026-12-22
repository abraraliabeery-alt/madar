<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A supplier in one company's own register (local merchants, factories, rental companies...). */
class Supplier extends Model
{
    use \App\Models\Concerns\Auditable, Concerns\TranslatesFields;

    protected $fillable = [
        'facility_id', 'name', 'category', 'contact_person', 'phone', 'email', 'vat_number', 'cr_number', 'iban',
        'address', 'payment_terms_days', 'notes', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'payment_terms_days' => 'integer'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function quotes()
    {
        return $this->hasMany(SupplierQuote::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** A supplier that orders or quotes point to is kept (deactivated instead of deleted). */
    public function isUsed(): bool
    {
        return $this->purchaseOrders()->exists() || $this->quotes()->exists();
    }
    public function translations()
    {
        return $this->hasMany(SupplierTranslation::class);
    }
}

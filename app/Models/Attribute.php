<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attribute extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'key',
        'required',
        'is_active',
        'category_id',
        'level_id',
        'facility_id',
        'entity_type',
        'min_value',
        'max_value',
        'icon',
        'Symbol',
        'show_in_card',
    ];

    public function values()
    {
        return $this->hasMany(AttributeValue::class);
    }

    public function options()
    {
        return $this->hasMany(AttributeOption::class)->with('translations')->orderBy('sort')->orderBy('id');
    }

    /** Platform-wide attributes plus the ones this facility defined itself (never another facility's), for one record type. */
    public function scopeVisibleTo($query, ?int $facilityId, string $entity = 'product')
    {
        return $query->where('attributes.entity_type', $entity)
            ->where(fn ($q) => $q->whereNull('attributes.facility_id')
                ->when($facilityId, fn ($w) => $w->orWhere('attributes.facility_id', $facilityId)));
    }

    public function scopeGlobal($query)
    {
        return $query->whereNull('attributes.facility_id')->where('attributes.entity_type', 'product');
    }

    protected $casts = [
        'required' => 'boolean',
        'is_active' => 'boolean',
        'show_in_card' => 'boolean',
    ];

    // العلاقات
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'attribute_values', 'attribute_id', 'entity_id')
            ->withPivotValue('entity_type', \App\Support\ProductAttributes::ENTITY);
    }

    /** The level of the company's project tree this field belongs to (null = by category). */
    public function level()
    {
        return $this->belongsTo(NodeLevel::class, 'level_id');
    }

    public function translations()
    {
        return $this->hasMany(AttributeTranslation::class);
    }

    /**
     * Get the products count for this attribute
     */
    public function getProductsCountAttribute()
    {
        return $this->products()->count();
    }

    /**
     * Scope to get attributes that should be shown in product cards
     */
    public function scopeShowInCard($query)
    {
        return $query->where('show_in_card', true);
    }

    /**
     * Scope to get attributes for a specific category that should be shown in cards
     */
    public function scopeShowInCardForCategory($query, $categoryId)
    {
        return $query->where('show_in_card', true)
                    ->where(function($q) use ($categoryId) {
                        $q->where('category_id', $categoryId)
                          ->orWhereNull('category_id');
                    });
    }

    /**
     * Get translation for specific locale
     */
    public function getTranslation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        return $this->translations()->where('locale', $locale)->first();
    }

    /**
     * Get name for specific locale
     */
    public function getTranslatedName($locale = null)
    {
        $translation = $this->getTranslation($locale);
        return $translation ? $translation->name : '';
    }

    /**
     * Get symbol for specific locale
     */
    public function getTranslatedSymbol($locale = null)
    {
        $translation = $this->getTranslation($locale);
        return $translation ? $translation->symbol : '';
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'image',
        'is_active',
        'is_featured',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
    ];

    // العلاقات
    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function facilities()
    {
        return $this->hasMany(Facility::class);
    }

    /**
     * Get all translations for this city
     */
    public function translations()
    {
        return $this->hasMany(CityTranslation::class);
    }

    /**
     * Get translation for a specific locale
     */
    public function translation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        return $this->translations()->where('locale', $locale)->first();
    }

    /**
     * Get localized name
     */
    public function getLocalizedNameAttribute()
    {
        // Uses the loaded translations when present (a list of cities costs one query, not one per city)
        $translation = $this->relationLoaded('translations') ? $this->translations->firstWhere('locale', app()->getLocale()) : $this->translation();
        return ($translation?->name) ?: $this->name;
    }

    /**
     * Get localized description
     */
    public function getLocalizedDescriptionAttribute()
    {
        $translation = $this->translation();
        return $translation ? $translation->description : $this->description;
    }

    /**
     * Get name in English (for backward compatibility)
     */
    public function getNameEnAttribute()
    {
        $translation = $this->translation('en');
        return $translation ? $translation->name : null;
    }

    /**
     * Get description in English (for backward compatibility)
     */
    public function getDescriptionEnAttribute()
    {
        $translation = $this->translation('en');
        return $translation ? $translation->description : null;
    }

    /**
     * Get the city image URL with fallback.
     */
    public function getImageUrlAttribute()
    {
        // pollinations.ai now refuses hot-linked images (402), so seeded city images never load
        if ($this->image && !str_contains($this->image, 'image.pollinations.ai')) {
            if (strpos($this->image, '://') !== false) {
                return $this->image;
            }
            return asset('storage/' . $this->image);
        }

        return 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?ixlib=rb-4.0.3&auto=format&fit=crop&w=500&q=80';
    }

    /**
     * Get the active cities
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get the featured cities
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Get cities ordered by sort order
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('name', 'asc');
    }

    /**
     * Get products count for this city
     */
    public function getProductsCountAttribute()
    {
        return $this->products()->where('is_active', true)->count();
    }

    /**
     * Get facilities count for this city
     */
    public function getFacilitiesCountAttribute()
    {
        return $this->facilities()->where('is_active', true)->count();
    }
}

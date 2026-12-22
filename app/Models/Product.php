<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use \App\Models\Concerns\Auditable;

    /** Counters change on every visit: not an audit event. */
    public function auditExclude(): array
    {
        return ['created_at', 'updated_at', 'views_count', 'rating', 'rating_count'];
    }

    use HasFactory, SoftDeletes;

    protected $fillable = [
        'address',
        'is_featured',
        'is_verified',
        'main_image',
        'video',
        'image_gallery',
        'latitude',
        'longitude',
        'google_maps_url',
        'facility_id',
        'owner_user_id',
        'seller_user_id',
        'category_id',
        'city_id',
        'neighborhood_id',
        'street_id',
        'status_id',
        'parent_id',
        'level_id',
        'lifecycle_stage_id',
        'stage_entered_at',
        'owner_id',
        'package_id',
        'views_count',
        'rating',
        'rating_count',
        'booking_number',
        'available_from',
        'available_to',
        'contact_phone',
        'contact_email',
        'additional_info',
        // Factory / supplier products (categories under MaterialCatalog::ROOT)
        'price_unit',
        'min_order_qty',
        'lead_time_days',
        'availability',
        'price_on_request',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'is_verified' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'image_gallery' => 'array',
        'price_on_request' => 'boolean',
        'min_order_qty' => 'float',
        'lead_time_days' => 'integer',
        'additional_info' => 'array',
        'rating' => 'float',
        'available_from' => 'date',
        'available_to' => 'date',
        'stage_entered_at' => 'datetime',
    ];

    // العلاقات
    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function neighborhood()
    {
        return $this->belongsTo(Neighborhood::class);
    }

    public function street()
    {
        return $this->belongsTo(Street::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function parent()
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    /** The company-defined level of this node in its project tree (null on records from before levels). */
    public function level()
    {
        return $this->belongsTo(NodeLevel::class, 'level_id');
    }

    /**
     * The one definition of "a project": a node whose level is a project level; a product without a level is a project
     * when it has no parent (how projects were recognised before levels existed).
     * Works on Eloquent and on plain query builders (validation rules): pass the products table alias when joined.
     */
    public static function constrainToProjects($query, string $table = 'products')
    {
        return $query->where(function ($q) use ($table) {
            $q->where(fn ($legacy) => $legacy->whereNull($table . '.level_id')->whereNull($table . '.parent_id'))
                ->orWhereIn($table . '.level_id', fn ($levels) => $levels->select('id')->from('node_levels')->where('is_project_root', true));
        });
    }

    public function scopeProjects($query)
    {
        return static::constrainToProjects($query, $this->getTable());
    }

    /** A factory or supplier product (its category is under "مواد البناء"), not a property. */
    public function isMaterial(): bool
    {
        return \App\Services\MaterialCatalog::isMaterialCategory($this->category_id);
    }

    public function scopeMaterials($query)
    {
        return $query->whereIn($this->getTable() . '.category_id', \App\Services\MaterialCatalog::categoryIds() ?: [0]);
    }

    /** Properties only: leaves factory and supplier products out of property lists, the home page and the map. */
    public function scopeWithoutMaterials($query)
    {
        $ids = \App\Services\MaterialCatalog::categoryIds();

        return $ids ? $query->where(fn ($q) => $q->whereNull($this->getTable() . '.category_id')->orWhereNotIn($this->getTable() . '.category_id', $ids)) : $query;
    }

    public function isProject(): bool
    {
        if ($this->level_id) {
            return (bool) ($this->relationLoaded('level') ? $this->level?->is_project_root : NodeLevel::whereKey($this->level_id)->value('is_project_root'));
        }

        return $this->parent_id === null;
    }

    /** Ancestors from the top of the tree down to the direct parent (same facility only). */
    public function ancestors(): \Illuminate\Support\Collection
    {
        $out = collect();
        $seen = [$this->id];
        $current = $this;
        while ($current->parent_id && !in_array($current->parent_id, $seen, true) && count($seen) < 50) {
            $current = static::where('facility_id', $this->facility_id)->find($current->parent_id);
            if (!$current) {
                break;
            }
            $out->prepend($current);
            $seen[] = $current->id;
        }

        return $out;
    }

    /** The project this node belongs to (itself when it is one), or null when no ancestor is a project. */
    public function projectRoot(): ?Product
    {
        if ($this->isProject()) {
            return $this;
        }

        return $this->ancestors()->reverse()->first(fn ($p) => $p->isProject());
    }

    public function propertyOwner()
    {
        return $this->belongsTo(Owner::class, 'owner_id');
    }

    public function children()
    {
        return $this->hasMany(Product::class, 'parent_id');
    }

    public function lifecycleStage()
    {
        return $this->belongsTo(CategoryProductLifecycleStage::class, 'lifecycle_stage_id');
    }

    public function siteVisits()
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function stageDueAt(): ?\Illuminate\Support\Carbon
    {
        $stage = $this->lifecycleStage;
        if (!$stage || !$this->stage_entered_at || !$stage->sla_hours) {
            return null;
        }
        return $this->stage_entered_at->copy()->addHours($stage->sla_hours);
    }

    /**
     * What still stands between a project in its last stage and being complete:
     * schedule progress below 100% (when it has a schedule) and tasks not yet done.
     */
    public function completionGaps(): array
    {
        $phases = \App\Models\ProjectPhase::where('product_id', $this->id)->get(['progress', 'weight']);
        $weight = $phases->sum(fn ($p) => (float) ($p->weight ?: 1));
        $progress = $phases->isNotEmpty() && $weight > 0
            ? round($phases->sum(fn ($p) => (float) $p->progress * (float) ($p->weight ?: 1)) / $weight, 1)
            : null;
        $openTasks = \App\Models\Task::where('product_id', $this->id)->whereNotIn('status', ['done', 'cancelled'])->count();

        return ['progress' => $progress, 'open_tasks' => $openTasks];
    }

    /** In the last stage with the schedule finished and no open task. */
    public function isComplete(): bool
    {
        if (!($this->lifecycleStage?->is_terminal)) {
            return false;
        }
        $gaps = $this->completionGaps();

        return ($gaps['progress'] === null || $gaps['progress'] >= 100) && $gaps['open_tasks'] === 0;
    }

    public function isStageOverdue(): bool
    {
        $due = $this->stageDueAt();
        return $due !== null && now()->greaterThan($due) && !($this->lifecycleStage?->is_terminal);
    }

    public function statusHistory()
    {
        return $this->morphMany(Statusable::class, 'statusable')->latest();
    }

    public function approvals()
    {
        return $this->morphMany(Approval::class, 'approvable')->latest();
    }

    /**
     * IDs of all descendant products (children, grandchildren, ...)
     */
    public function descendantIds(): array
    {
        $ids = [];
        $queue = [$this->id];
        while ($queue) {
            $level = static::whereIn('parent_id', $queue)->pluck('id')->all();
            $ids = array_merge($ids, $level);
            $queue = $level;
        }
        return $ids;
    }

    /**
     * True if $candidateId is this product or one of its descendants
     * (used to prevent circular parent references)
     */
    public function isSelfOrDescendant(int $candidateId): bool
    {
        return $candidateId === $this->id || in_array($candidateId, $this->descendantIds(), true);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function paymentCertificates()
    {
        return $this->hasMany(PaymentCertificate::class, 'product_id');
    }

    public function variationOrders()
    {
        return $this->hasMany(VariationOrder::class, 'product_id');
    }

    public function translations()
    {
        return $this->hasMany(ProductTranslation::class);
    }

    public function attributes()
    {
        // Field values live typed in attribute_values (entity_type 'product'). `$attribute->pivot->value` reads the value as
        // text; attach / updateExistingPivot with ['value' => ...] store it in the column of the field's type.
        return $this->belongsToMany(Attribute::class, 'attribute_values', 'entity_id', 'attribute_id')
            ->using(ProductAttributePivot::class)
            ->withPivotValue('entity_type', \App\Support\ProductAttributes::ENTITY)
            ->withPivot(['facility_id', 'value_text', 'value_number', 'value_date', 'value_bool', 'option_id'])
            ->withTimestamps();
    }


    public function features()
    {
        return $this->belongsToMany(Feature::class, 'product_feature');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function favoredByUsers()
    {
        return $this->morphToMany(User::class, 'favoritable', 'favorites', 'favoritable_id', 'user_id');
    }

    public function offers()
    {
        return $this->hasMany(Offer::class);
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function activeOffers()
    {
        return $this->offers()->active()->valid();
    }

    public function saleOffers()
    {
        return $this->offers()->where('offer_type', 'sale');
    }

    public function rentOffers()
    {
        return $this->offers()->where('offer_type', 'like', 'rent_%');
    }

    public function getActiveSaleOffers()
    {
        return $this->saleOffers()->active()->valid()->get();
    }

    public function getActiveRentOffers()
    {
        return $this->rentOffers()->active()->valid()->get();
    }

    /**
     * Get the lowest price from active offers
     */
    public function getLowestPrice()
    {
        $lowestOffer = $this->activeOffers()->orderBy('price', 'asc')->first();
        return $lowestOffer ? $lowestOffer->price : null;
    }

    /**
     * Get the highest price from active offers
     */
    public function getHighestPrice()
    {
        $highestOffer = $this->activeOffers()->orderBy('price', 'desc')->first();
        return $highestOffer ? $highestOffer->price : null;
    }

    /**
     * Get price range from active offers
     */
    public function getPriceRange()
    {
        $offers = $this->activeOffers()->get();
        if ($offers->isEmpty()) {
            return null;
        }

        $minPrice = $offers->min('price');
        $maxPrice = $offers->max('price');

        if ($minPrice == $maxPrice) {
            return $minPrice;
        }

        return [
            'min' => $minPrice,
            'max' => $maxPrice
        ];
    }

    /**
     * Get the primary offer (sale offer or first active offer)
     */
    public function getPrimaryOffer()
    {
        // First try to get a sale offer
        $saleOffer = $this->saleOffers()->active()->valid()->first();
        if ($saleOffer) {
            return $saleOffer;
        }

        // If no sale offer, get the first active offer
        return $this->activeOffers()->first();
    }

    /**
     * Get formatted price display
     */
    public function getFormattedPrice()
    {
        $primaryOffer = $this->getPrimaryOffer();
        if (!$primaryOffer) {
            return null;
        }

        $price = number_format($primaryOffer->price);
        
        // Add period indicator for rent offers
        if ($primaryOffer->isForRent()) {
            $period = $this->getRentPeriodText($primaryOffer->offer_type);
            return "{$price} / {$period}";
        }

        return "{$price}";
    }

    /**
     * Get rent period text
     */
    private function getRentPeriodText($offerType)
    {
        switch ($offerType) {
            case 'rent_daily':
                return __('products.rent_periods.daily');
            case 'rent_monthly':
                return __('products.rent_periods.monthly');
            case 'rent_yearly':
                return __('products.rent_periods.yearly');
            default:
                return '';
        }
    }

    /**
     * Check if product has active offers
     */
    public function hasActiveOffers()
    {
        return $this->activeOffers()->exists();
    }

    /**
     * Scope to filter products that have active offers
     */
    public function scopeWithActiveOffers($query)
    {
        return $query->whereHas('offers', function($q) {
            $q->where('is_active', true)
              ->where(function($dateQuery) {
                  $dateQuery->whereNull('valid_from')
                           ->orWhere('valid_from', '<=', now()->toDateString());
              })
              ->where(function($dateQuery) {
                  $dateQuery->whereNull('valid_to')
                           ->orWhere('valid_to', '>=', now()->toDateString());
              });
        });
    }




    // Gallery accessor - since image_gallery is a JSON field, not a relationship
    public function getGalleryAttribute()
    {
        return collect($this->image_gallery ?? []);
    }

    // Polymorphic relationship for statuses
    public function statuses()
    {
        return $this->morphToMany(Status::class, 'statusable', 'statusables');
    }

    // Accessor to get the current status
    public function getStatusAttribute()
    {
        return $this->statuses()->latest()->first();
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
     * Get title for specific locale
     */
    public function getTranslatedTitle($locale = null)
    {
        $translation = $this->translationOrFallback($locale, 'title');
        return $translation ? $translation->title : '';
    }

    /**
     * The row for the locale, else the default language, else any saved language: a name entered in one language still
     * shows in the others. Uses the loaded translations (no query per call when they were eager-loaded).
     */
    protected function translationOrFallback($locale, string $field)
    {
        $locale = $locale ?: app()->getLocale();
        $rows = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();
        $filled = $rows->filter(fn ($r) => trim((string) $r->{$field}) !== '');

        return $filled->firstWhere('locale', $locale)
            ?? $filled->firstWhere('locale', config('app.fallback_locale', 'ar'))
            ?? $filled->first();
    }

    /**
     * Get description for specific locale
     */
    public function getTranslatedDescription($locale = null)
    {
        $translation = $this->translationOrFallback($locale, 'description');
        return $translation ? $translation->description : '';
    }

    /**
     * Get title attribute (for backward compatibility)
     */
    public function getTitleAttribute()
    {
        return $this->getTranslatedTitle();
    }

    /**
     * Get description attribute (for backward compatibility)
     */
    public function getDescriptionAttribute()
    {
        return $this->getTranslatedDescription();
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByFacility($query, $facilityId)
    {
        return $query->where('facility_id', $facilityId);
    }



    // Accessors - Updated to use offers-based pricing
    public function getFormattedPriceAttribute()
    {
        return $this->getFormattedPrice();
    }



    /**
     * Backward-compatible image accessor.
     * Uses `image` attribute if explicitly set; otherwise falls back to `main_image`.
     */
    public function getImageAttribute()
    {
        // If an explicit `image` attribute exists in the model attributes, prefer it
        if (array_key_exists('image', $this->attributes) && $this->attributes['image']) {
            return $this->attributes['image'];
        }
        // Fallback to main_image
        return $this->main_image ?? null;
    }

    public function getImageUrlAttribute()
    {
        $image = $this->image; // uses accessor above
        if ($image) {
            return asset($image);
        }

        $categoryName = (string) optional($this->category)->name;
        $isLand = ($this->category_id == 7)
            || str_contains($categoryName, 'أراضي')
            || str_contains($categoryName, 'اراضي');

        return asset($isLand ? 'images/default-land.svg' : 'images/default-product.svg');
    }

    // Mutators
    public function setBookingNumberAttribute($value)
    {
        if (!$value) {
            $this->attributes['booking_number'] = 'BK' . strtoupper(uniqid());
        } else {
            $this->attributes['booking_number'] = $value;
        }
    }

    /**
     * Get attributes that should be displayed in product cards
     */
    public function getCardAttributesAttribute()
    {
        return $this->attributes()
            ->with('translations')
            ->where('show_in_card', true)
            ->where(function($query) {
                $query->where('category_id', $this->category_id)
                      ->orWhereNull('category_id');
            })
            ->get();
    }

    /**
     * Get the value of an attribute by its key.
     */
    public function getAttributeValueByKey($key)
    {
        $attributes = $this->relationLoaded('attributes') ? $this->getRelation('attributes') : $this->attributes()->get();
        $attribute = $attributes->firstWhere('key', $key);
        return $attribute ? $attribute->pivot->value : null;
    }

    /** A material's price with its unit: "180 ر.س / م²", or "السعر عند الطلب". */
    public function getMaterialPriceLabelAttribute(): string
    {
        $offers = $this->relationLoaded('offers') ? $this->getRelation('offers') : $this->offers()->get();
        $price = $offers->where('offer_type', 'sale')->where('is_active', true)->sortByDesc('id')->first()?->price;

        return \App\Services\MaterialCatalog::priceLabel($this, $price !== null ? (float) $price : null);
    }

    public function getPriceAttribute()
    {
        return $this->getLowestPrice() ?? 0;
    }

    public function getBedroomsAttribute()
    {
        return (int) $this->getAttributeValueByKey('bedrooms');
    }

    public function getBathroomsAttribute()
    {
        return (int) $this->getAttributeValueByKey('bathrooms');
    }

    public function getAreaAttribute()
    {
        return (float) $this->getAttributeValueByKey('area');
    }

    public function getFloorNumberAttribute()
    {
        return (int) $this->getAttributeValueByKey('floor_number');
    }

    public function getTotalFloorsAttribute()
    {
        return (int) $this->getAttributeValueByKey('total_floors');
    }

    public function getParkingSpacesAttribute()
    {
        return (int) $this->getAttributeValueByKey('parking_spaces');
    }

    public function getFurnishedAttribute()
    {
        return (bool) $this->getAttributeValueByKey('furnished');
    }

    public function getAvailableForRentAttribute()
    {
        return $this->rentOffers()->exists();
    }

    public function getAvailableForSaleAttribute()
    {
        return $this->saleOffers()->exists();
    }

    public function getListingTypeAttribute()
    {
        $hasSale = $this->saleOffers()->exists();
        $hasRent = $this->rentOffers()->exists();

        if ($hasSale && $hasRent) {
            return 'both';
        }

        if ($hasSale) {
            return 'sale';
        }

        if ($hasRent) {
            return 'rent';
        }

        return null;
    }

    public function getRentPeriodAttribute()
    {
        $offer = $this->rentOffers()->first();
        return $offer ? $offer->offer_type : null;
    }
}

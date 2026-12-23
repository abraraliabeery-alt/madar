<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Facility extends Model
{
    use HasFactory, \App\Models\Concerns\TranslatesFields;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'address',
        'phone',
        'email',
        'collection_target',
        'notification_email',
        'booking_advance_days',
        'max_booking_duration',
        'auto_approve_bookings',
        'website',
        'license_number',
        'license_expiry',
        'is_active',
        'is_primary',
        'is_verified',
        'is_featured',
        'logo_path',
        'header',
        'latitude',
        'longitude',
        'google_maps_url',
        'rating',
        'rating_count',
        'products_count',
        'facility_category_id',
        'city_id',
        'owner_user_id',
        // Customization fields
        'primary_color',
        'secondary_color',
        'accent_color',
        'background_color',
        'text_color',
        'secondary_text_color',
        'font_family',
        'hero_background_type',
        'hero_background_value',
        'hero_overlay_opacity',
        'layout_style',
        'button_style',
        'logo_position',
        'enable_animations',
        'enable_parallax',
        'custom_css',
        'facebook_url',
        'twitter_url',
        'instagram_url',
        'linkedin_url',
        'meta_keywords',
        'meta_description',
        'tax_number',
        'saudi_ownership_pct', // نسبة ملكية السعوديين والخليجيين (للزكاة)
        'accounting_framework', // ifrs_full | ifrs_sme
        'fiscal_year_start_month', // 1..12
        'established_year',
        'commercial_register_number',
        'contractor_classification',
        'iban',
        'customization_settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
        'is_verified' => 'boolean',
        'is_featured' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'rating' => 'float',
        'license_expiry' => 'date',
        // Customization casts
        'enable_animations' => 'boolean',
        'enable_parallax' => 'boolean',
        'customization_settings' => 'array',
    ];

    protected static function booted()
    {
        static::deleting(fn (Facility $facility) => \App\Support\DeletionGuard::ensureDeletable($facility));
        static::created(function (Facility $facility) {
            try {
                $createdBy = $facility->owner_user_id
                    ?? \Illuminate\Support\Facades\Auth::id()
                    ?? \App\Models\User::orderBy('id')->value('id');
                if (!ChartOfAccount::where('facility_id', $facility->id)->exists()) {
                    ChartOfAccount::createDefaultAccounts($facility->id, $createdBy);
                }
                \App\Support\ContractingLedger::ensureAll($facility->id);
                if (!AccountingPeriod::where('facility_id', $facility->id)->exists()) {
                    AccountingPeriod::createMonthlyPeriods(now()->year, $facility->id, $createdBy);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Facility accounting seed failed: ' . $e->getMessage());
            }
        });
    }

    // العلاقات
    public function facilityCategory()
    {
        return $this->belongsTo(FacilityCategory::class);
    }

    /** The lines of business this company has switched on (see BusinessActivity). */
    public function activities()
    {
        return $this->belongsToMany(BusinessActivity::class, 'facility_activities')->withTimestamps();
    }

    /** Active activity codes of this company, read once per model instance (the menu asks several times a page). */
    private ?array $activeActivityCodes = null;

    public function hasActivity(string $code): bool
    {
        $this->activeActivityCodes ??= $this->activities()->where('business_activities.is_active', true)->pluck('business_activities.code')->all();

        return in_array($code, $this->activeActivityCodes, true);
    }

    public function forgetActivities(): void
    {
        $this->activeActivityCodes = null;
    }

    // Alias for backward compatibility in views expecting $facility->category
    public function category()
    {
        return $this->belongsTo(FacilityCategory::class, 'facility_category_id');
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function setting()
    {
        return $this->hasOne(FacilitySetting::class);
    }

    

    public function users()
    {
        return $this->belongsToMany(User::class, 'facility_user');
    }

    /** ifrs_full (full IFRS as endorsed by SOCPA) or ifrs_sme (IFRS for SMEs). Unset = ifrs_full. */
    public function accountingFramework(): string
    {
        return $this->accounting_framework === 'ifrs_sme' ? 'ifrs_sme' : 'ifrs_full';
    }

    public function isSmeFramework(): bool
    {
        return $this->accountingFramework() === 'ifrs_sme';
    }

    /** First month of the company's fiscal year (1 = January). */
    public function fiscalYearStartMonth(): int
    {
        $m = (int) $this->fiscal_year_start_month;

        return $m >= 1 && $m <= 12 ? $m : 1;
    }

    public function isContractor(): bool
    {
        return $this->facilityCategory?->platform_mode === 'contracting';
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    public function tenders()
    {
        return $this->hasMany(FacilityTender::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function tenants()
    {
        return $this->hasMany(Tenant::class);
    }

    public function maintenanceRequests()
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    public function owners()
    {
        return $this->hasMany(Owner::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function offers()
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * Facility staff = linked users who are not client-only users
     * (clients appear in facility_user for CRM but must not be assignable).
     */
    public function staff()
    {
        $clientRoleId = \Illuminate\Support\Facades\DB::table('roles')->where('name', 'client')->value('id');
        $staffRoleIds = \Illuminate\Support\Facades\DB::table('roles')->whereIn('name', ['facility', 'admin', 'moderator'])->pluck('id');

        return $this->users()->where(function ($q) use ($clientRoleId, $staffRoleIds) {
            $q->whereDoesntHave('roles', fn ($r) => $r->where('roles.id', $clientRoleId))
                ->orWhereHas('roles', fn ($r) => $r->whereIn('roles.id', $staffRoleIds));
        });
    }

    public function executionBids()
    {
        return $this->hasMany(\App\Models\ExecutionBid::class, 'executor_facility_id');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function tasks()
    {
        // Tasks have no facility_id: a task belongs to the facility when one of its
        // users created it or is assigned to it (same scope as FacilityTaskController).
        $userIds = $this->users()->pluck('users.id');

        return \App\Models\Task::query()->where(function ($scope) use ($userIds) {
            $scope->whereIn('created_by', $userIds)
                ->orWhereHas('users', fn ($q) => $q->whereIn('users.id', $userIds));
        });
    }

    /** Editable headings of the public site, one row per language. */
    public function siteTexts()
    {
        return $this->hasMany(FacilitySiteTextTranslation::class);
    }

    public function translations()
    {
        return $this->hasMany(FacilityTranslation::class);
    }

    public function trName(): string
    {
        return $this->tr('name') ?: (string) $this->name;
    }

    public function roles()
    {
        return $this->hasMany(Role::class);
    }

    public function documents()
    {
        return $this->hasMany(FacilityDocument::class);
    }

    public function gallery()
    {
        // Return an empty collection since facilities don't have image_gallery field
        // This prevents eager loading issues
        return collect();
    }

    public function favoredByUsers()
    {
        return $this->morphToMany(User::class, 'favoritable', 'favorites', 'favoritable_id', 'user_id');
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

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('facility_category_id', $categoryId);
    }

    /**
     * Determine if this facility is eligible to act as an execution provider
     * based purely on its category/config, without changing database schema.
     */
    public function isExecutionEligible(): bool
    {
        if (!$this->facilityCategory) {
            return false;
        }

        if (config('services.execution.require_qualification_docs', false)) {
            $hasDoc = false;
            try {
                $hasDoc = $this->documents()
                    ->where('type', 'commercial_register')
                    ->where('status', 'active')
                    ->exists();
            } catch (\Throwable $e) {
                $hasDoc = false;
            }

            if (!$hasDoc) {
                $docs = (array) ($this->customization_settings['qualification_docs'] ?? []);
                $cr = (array) ($docs['commercial_register'] ?? []);
                $path = trim((string) ($cr['path'] ?? ''));
                if ($path === '') {
                    return false;
                }
            }
        }

        // Simple rule: only certain categories are considered "executors".
        // This can later be moved to config or extended, but no schema change is needed.
        // If the category has a platform mode, restrict eligibility.
        if ($this->facilityCategory->platform_mode !== null) {
            return $this->facilityCategory->isContracting();
        }

        $allowedCategoryIds = config('services.execution.allowed_facility_category_ids', []);

        if (!empty($allowedCategoryIds)) {
            return in_array($this->facility_category_id, $allowedCategoryIds, true);
        }

        // Fallback: allow all active categories if no explicit config is set.
        return (bool) $this->facilityCategory->is_active;
    }

    // Accessors
    public function getFormattedRatingAttribute()
    {
        return number_format($this->rating, 1) . '/5';
    }

    public function getLogoUrlAttribute()
    {
        $logoPath = $this->getRawOriginal('logo_path');
        return $logoPath ? asset($logoPath) : asset('images/madar-negotiation-logo.svg');
    }

    public function getLogoPathAttribute()
    {
        return $this->getRawOriginal('logo_path');
    }

    public function getHeaderUrlAttribute()
    {
        return $this->header ? asset($this->header) : asset('images/default-header.jpg');
    }

    // Customization Helper Methods
    public function getCustomizationAttribute()
    {
        return [
            'colors' => [
                'primary' => $this->primary_color ?? '#2563eb',
                'secondary' => $this->secondary_color ?? '#1e40af',
                'accent' => $this->accent_color ?? '#f59e0b',
                'background' => $this->background_color ?? '#ffffff',
                'text' => $this->text_color ?? '#374151',
                'secondary_text' => $this->secondary_text_color ?? '#6b7280',
            ],
            'typography' => [
                'font_family' => $this->font_family ?? 'figtree',
            ],
            'hero' => [
                'background_type' => $this->hero_background_type ?? 'gradient',
                'background_value' => $this->hero_background_value,
                'overlay_opacity' => $this->hero_overlay_opacity ?? '20',
            ],
            'layout' => [
                'style' => $this->layout_style ?? 'modern',
                'button_style' => $this->button_style ?? 'rounded',
                'logo_position' => $this->logo_position ?? 'left',
            ],
            'effects' => [
                'animations' => $this->enable_animations ?? true,
                'parallax' => $this->enable_parallax ?? true,
            ],
            'social' => [
                'facebook' => $this->facebook_url,
                'twitter' => $this->twitter_url,
                'instagram' => $this->instagram_url,
                'linkedin' => $this->linkedin_url,
            ],
        ];
    }

    public function getCssVariablesAttribute()
    {
        $customization = $this->customization;
        
        return [
            '--primary-color' => $customization['colors']['primary'],
            '--secondary-color' => $customization['colors']['secondary'],
            '--accent-color' => $customization['colors']['accent'],
            '--background-color' => $customization['colors']['background'],
            '--text-color' => $customization['colors']['text'],
            '--secondary-text-color' => $customization['colors']['secondary_text'],
            '--font-family' => $this->getFontFamilyValue($customization['typography']['font_family']),
        ];
    }

    public function getHeroBackgroundUrlAttribute(): ?string
    {
        $value = $this->getRawOriginal('hero_background_value');
        if (!$value) {
            return null;
        }
        // القيم القديمة قد تكون URL كاملة؛ الجديدة مسار نسبي على قرص public
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }
        return asset($value);
    }

    public function getHeroBackgroundStyleAttribute()
    {
        $hero = $this->customization['hero'];
        
        switch ($hero['background_type']) {
            case 'color':
                return "background-color: {$hero['background_value']};";
            case 'image':
                $url = $this->hero_background_url;
                return $url ? "background-image: url('{$url}'); background-size: cover; background-position: center;" : '';
            case 'gradient':
            default:
                $primary = $this->primary_color ?? '#2563eb';
                $secondary = $this->secondary_color ?? '#1e40af';
                return "background: linear-gradient(135deg, {$secondary}, {$primary});";
        }
    }

    public function getFontFamilyValue($fontFamily)
    {
        $fontMap = [
            // Arabic-first fonts
            'tajawal' => "'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif",
            'almarai' => "'Almarai', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif",
            'ibm-plex-arabic' => "'IBM Plex Sans Arabic', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif",
            'readex' => "'Readex Pro', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif",
            'el-messiri' => "'El Messiri', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif",
            // Latin fonts (Arabic letters fall back to Tajawal)
            'figtree' => "'Figtree', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
            'inter' => "'Inter', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
            'poppins' => "'Poppins', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif", 
            'roboto' => "'Roboto', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Helvetica Neue', Arial, sans-serif",
            'open-sans' => "'Open Sans', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
            'lato' => "'Lato', 'Tajawal', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
            'cairo' => "'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif",
            'default' => "'Tajawal', 'Figtree', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
        ];
        
        return $fontMap[$fontFamily] ?? $fontMap['default'];
    }

    public function hasCustomization()
    {
        return !empty($this->primary_color) || 
               !empty($this->secondary_color) ||
               !empty($this->custom_css) ||
               !empty($this->hero_background_value);
    }

    public function resetCustomization()
    {
        $this->update([
            'primary_color' => '#2563eb',
            'secondary_color' => '#1e40af',
            'accent_color' => '#f59e0b',
            'background_color' => '#ffffff',
            'text_color' => '#374151',
            'secondary_text_color' => '#6b7280',
            'font_family' => 'figtree',
            'hero_background_type' => 'gradient',
            'hero_background_value' => null,
            'hero_overlay_opacity' => '20',
            'layout_style' => 'modern',
            'button_style' => 'rounded',
            'logo_position' => 'left',
            'enable_animations' => true,
            'enable_parallax' => true,
            'custom_css' => null,
        ]);
    }
}

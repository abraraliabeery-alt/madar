<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;
    // إضافة softDeletes إذا كان مطلوبا
    // use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'is_multilanguage_enabled',
        'phone_number',
        'phone',
        'email',
        'name',
        'email_verified_at',
        'password',
        'avatar',
        'profile_picture',
        'bio',
        'location',
        'date_of_birth',
        'gender',
        'phone_verified_at',
        'last_login_at',
        'two_factor_enabled',
        'notification_settings',
        'privacy_settings',
        'preferences',
        'security_settings',
        'password_changed_at',
        'bank_account',
        'role_id',
        'facility_id',
        'latitude',
        'longitude',
        'google_maps_url',
        'primary_role',
        'referral_code',
        'referred_by_user_id',
        'facebook',
        'twitter',
        'instagram',
        'linkedin',
        'snapchat',
        'tiktok',
        'pinterest',
        'youtube',
        'whatsapp_number',
        'telegram',
        'notification_email',
        'notification_sms',
        'notification_push',
        'notification_frequency',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'phone_key',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'date_of_birth' => 'date',
            'is_multilanguage_enabled' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'notification_email' => 'boolean',
            'notification_sms' => 'boolean',
            'notification_push' => 'boolean',
            'notification_settings' => 'array',
            'privacy_settings' => 'array',
            'preferences' => 'array',
            'security_settings' => 'array',
        ];
    }

    /** False only between uploading the code and running the migration that adds the column. */
    private static function hasPhoneKey(): bool
    {
        static $has = false;

        return $has = $has || \Illuminate\Support\Facades\Schema::hasColumn('users', 'phone_key');
    }

    protected static function booted()
    {
        static::creating(function ($user) {
            if (empty($user->referral_code)) {
                do {
                    $code = strtoupper(\Illuminate\Support\Str::random(8));
                } while (self::where('referral_code', $code)->exists());
                $user->referral_code = $code;
            }
        });
        // One account per phone number, however it is written (05…, 9665…, +9665…)
        static::saving(function ($user) {
            if ($user->isDirty('phone_number') && self::hasPhoneKey()) {
                $user->phone_key = \App\Support\Phone::key($user->phone_number);
                if ($user->phone_key && self::where('phone_key', $user->phone_key)->whereKeyNot($user->id ?? 0)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['phone_number' => __('رقم الجوال مستخدم في حساب آخر')]);
                }
            }
        });
        static::deleting(fn ($user) => \App\Support\DeletionGuard::ensureDeletable($user));
    }

    // العلاقات
    public function facilities()
    {
        $relation = $this->belongsToMany(Facility::class, 'facility_user');

        // A user who belongs to several companies of a group works in the one they picked (الشركة الحالية):
        // it comes first, so every "the user's company" lookup across the app follows that choice.
        if ($current = $this->currentFacilityChoice()) {
            $relation->orderByRaw('facilities.id = ? DESC', [$current])->orderBy('facilities.id');
        } else {
            $relation->orderBy('facility_user.id');   // the company they joined first
        }

        return $relation;
    }

    /** Session key holding the company the signed-in user switched to. */
    public const CURRENT_FACILITY_SESSION_KEY = 'current_facility_id';

    /** The company this user picked in the switcher: only for the signed-in user, never in console or for other users. */
    public function currentFacilityChoice(): ?int
    {
        try {
            if (!app()->bound('session.store') || (int) auth()->id() !== (int) $this->id) {
                return null;
            }
            $id = (int) app('session.store')->get(self::CURRENT_FACILITY_SESSION_KEY);

            return $id > 0 ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Return the main facility for the user; for admins, create one if missing.
     */
    public function mainFacility()
    {
        $facility = $this->facilities()->first();

        if ($facility) {
            return $facility;
        }

        if ($this->hasRole('admin')) {
            return $this->createMainFacility();
        }

        return null;
    }

    private function createMainFacility()
    {
        $hybridCategory = FacilityCategory::query()
            ->where('platform_mode', 'lifecycle')
            ->first();

        if (! $hybridCategory) {
            $hybridCategory = FacilityCategory::create([
                'name' => 'hybrid',
                'display_name' => 'شركة قابضة / مطور',
                'description' => 'منشأة هجينة تجمع بين العقارات والمقاولات',
                'is_active' => true,
                'platform_mode' => 'lifecycle',
            ]);
        }

        $facility = Facility::firstOrCreate(
            ['owner_user_id' => $this->id],
            [
                'name' => $this->name . ' (Main)',
                'slug' => \Illuminate\Support\Str::slug($this->name . '-main-' . $this->id),
                'facility_category_id' => $hybridCategory->id,
                'is_active' => true,
                'is_verified' => true,
                'is_primary' => true,
                'owner_user_id' => $this->id,
            ]
        );

        $this->facilities()->syncWithoutDetaching($facility->id);

        return $facility;
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'user_facility_role');
    }

    public function translations()
    {
        return $this->hasMany(UserTranslation::class);
    }

    /**
     * True when user_translations has its columns. On a database where that table is still the empty stub (no
     * user_id/locale/name), names in other languages are skipped instead of breaking the user screens.
     */
    public static function hasNameTranslations(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('user_translations', 'locale');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'owner_user_id');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function supportTickets()
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function favoriteProducts()
    {
        return $this->morphedByMany(Product::class, 'favoritable', 'favorites', 'user_id', 'favoritable_id');
    }

    public function favoriteFacilities()
    {
        return $this->morphedByMany(Facility::class, 'favoritable', 'favorites', 'user_id', 'favoritable_id');
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function ownedContracts()
    {
        return $this->hasMany(Contract::class, 'owner_id');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Check if user has a specific role
     *
     * @param string $role
     * @return bool
     */
    public function hasRole($role)
    {
        // Check primary role first
        if ($this->primary_role === $role) {
            return true;
        }

        // Platform roles only (admin, facility, client…): a company's own job roles live in the same
        // table with a facility_id and must never count as a platform role, whatever they are named.
        return $this->roles()->where('name', $role)->whereNull('roles.facility_id')->exists();
    }

    /**
     * Check if user has any of the given roles
     *
     * @param array $roles
     * @return bool
     */
    public function hasAnyRole($roles)
    {
        if (is_string($roles)) {
            return $this->hasRole($roles);
        }

        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all of the given roles
     *
     * @param array $roles
     * @return bool
     */
    public function hasAllRoles($roles)
    {
        foreach ($roles as $role) {
            if (!$this->hasRole($role)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Assign a role to the user
     *
     * @param string $roleName
     * @return bool
     */
    public function assignRole($roleName)
    {
        $role = Role::where('name', $roleName)->first();

        if (!$role) {
            return false;
        }

        $this->roles()->syncWithoutDetaching([$role->id => ['facility_id' => null]]);

        if (is_null($this->primary_role)) {
            $this->primary_role = $roleName;
            $this->save();
        }

        return true;
    }

    /**
     * Remove a role from the user
     *
     * @param string $roleName
     * @return bool
     */
    public function removeRole($roleName)
    {
        $role = Role::where('name', $roleName)->first();

        if (!$role) {
            return false;
        }

        $this->roles()->detach($role->id);

        return true;
    }

    /**
     * Check if user has a specific permission
     *
     * @param string $permission
     * @return bool
     */
    public function hasPermission($permission)
    {
        // Check through roles
        foreach ($this->roles as $role) {
            if ($role->permissions()->whereHas('translations', function($query) use ($permission) {
                $query->where('name', $permission);
            })->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has any of the given permissions
     *
     * @param array $permissions
     * @return bool
     */
    public function hasAnyPermission($permissions)
    {
        if (is_string($permissions)) {
            return $this->hasPermission($permissions);
        }

        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all of the given permissions
     *
     * @param array $permissions
     * @return bool
     */
    public function hasAllPermissions($permissions)
    {
        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    public function referrals()
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function referredBy()
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function referredUsers()
    {
        return $this->hasMany(User::class, 'referred_by_user_id');
    }

    public function referralLink()
    {
        if (empty($this->referral_code)) {
            do {
                $code = strtoupper(\Illuminate\Support\Str::random(8));
            } while (self::where('referral_code', $code)->exists());
            $this->referral_code = $code;
            $this->save();
        }

        return url('/register?ref=' . $this->referral_code);
    }

    // علاقات إضافية حسب الحاجة...
}

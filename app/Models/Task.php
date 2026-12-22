<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'deadline',
        'created_by',
        'status',
        'priority',
        'type',
    ];

    protected $casts = [
        'deadline' => 'datetime',
    ];

    // العلاقات
    public function users()
    {
        return $this->belongsToMany(User::class, 'task_user');
    }

    /** The project (top-level product) this task is for, if any. */
    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** First assignee, for compact lists that show one name. */
    public function getAssignedToAttribute(): ?User
    {
        return $this->users->first();
    }

    public function gallery()
    {
        return $this->hasMany(TaskGallery::class);
    }

    public function translations()
    {
        return $this->hasMany(TaskTranslation::class);
    }

    /** Name in the current locale, falling back to any saved translation. */
    public function getTranslatedName($locale = null): ?string
    {
        $locale = $locale ?: app()->getLocale();
        $translation = $this->translations->firstWhere('locale', $locale) ?? $this->translations->first();

        return $translation?->name;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One level of a company's project tree (its name is data: "أرض", "مشروع", "Building", "Floor"... whatever the company
 * calls it). Behaviour comes only from the flags: is_project_root, is_sellable, has_area.
 */
class NodeLevel extends Model
{
    protected $fillable = [
        'facility_id', 'key', 'sort', 'icon', 'is_active', 'is_project_root', 'is_sellable', 'has_area', 'area_attribute_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_project_root' => 'boolean',
        'is_sellable' => 'boolean',
        'has_area' => 'boolean',
        'sort' => 'integer',
    ];

    public function translations()
    {
        return $this->hasMany(NodeLevelTranslation::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    /** Levels that may sit directly under this one. */
    public function children()
    {
        return $this->belongsToMany(NodeLevel::class, 'node_level_children', 'level_id', 'child_level_id')->withTimestamps();
    }

    /** Levels this one may sit directly under. */
    public function parents()
    {
        return $this->belongsToMany(NodeLevel::class, 'node_level_children', 'child_level_id', 'level_id')->withTimestamps();
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'level_id');
    }

    public function fields()
    {
        return $this->hasMany(Attribute::class, 'level_id');
    }

    public function areaAttribute()
    {
        return $this->belongsTo(Attribute::class, 'area_attribute_id');
    }

    public function scopeForFacility($query, ?int $facilityId)
    {
        return $query->where('node_levels.facility_id', $facilityId ?? 0);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort')->orderBy('id');
    }

    /** Active levels allowed directly under this one, in order. */
    public function allowedChildren()
    {
        return $this->children()->where('node_levels.is_active', true)->where('node_levels.facility_id', $this->facility_id)
            ->with('translations')->orderBy('sort')->orderBy('node_levels.id')->get();
    }

    public function allows(?NodeLevel $child): bool
    {
        return $child !== null && $child->facility_id === $this->facility_id
            && $this->children()->where('node_levels.id', $child->id)->exists();
    }

    private function translation(?string $locale = null): ?NodeLevelTranslation
    {
        $locale ??= app()->getLocale();
        $rows = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();

        return $rows->firstWhere('locale', $locale) ?? $rows->firstWhere('locale', 'ar') ?? $rows->first();
    }

    public function getTranslatedName(?string $locale = null): string
    {
        return (string) ($this->translation($locale)?->name ?? ('#' . $this->id));
    }

    public function getTranslatedPluralName(?string $locale = null): string
    {
        $t = $this->translation($locale);

        return (string) ($t?->plural_name ?: ($t?->name ?? ('#' . $this->id)));
    }

    public function getNameAttribute(): string
    {
        return $this->getTranslatedName();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One choice of a list field. `label` reads in the current language (then the default language, then the option's
 * base label); the base label stays in attribute_options.label and is what other languages fall back to.
 */
class AttributeOption extends Model
{
    protected $fillable = ['attribute_id', 'label', 'sort'];

    public function attribute()
    {
        return $this->belongsTo(Attribute::class);
    }

    public function translations()
    {
        return $this->hasMany(AttributeOptionTranslation::class);
    }

    public function getLabelAttribute($base): string
    {
        return $this->labelIn(app()->getLocale()) ?? (string) $base;
    }

    /** The label written for one language, else the default language's (null when neither is filled). */
    public function labelIn(string $locale, bool $fallback = true): ?string
    {
        $rows = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();
        $pick = fn ($l) => trim((string) ($rows->firstWhere('locale', $l)?->label ?? '')) ?: null;

        return $pick($locale) ?? ($fallback ? $pick(config('app.fallback_locale', 'ar')) : null);
    }

    /** Every way this option is written (base label and each language), to match a posted or imported text. */
    public function allLabels(): array
    {
        $rows = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();

        return collect([$this->attributes['label'] ?? null])->merge($rows->pluck('label'))->map(fn ($l) => trim((string) $l))->filter()->unique()->values()->all();
    }
}

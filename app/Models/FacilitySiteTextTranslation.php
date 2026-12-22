<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacilitySiteTextTranslation extends Model
{
    /** Editable text fields of the public site, in display order. */
    public const FIELDS = [
        'hero_title', 'hero_subtitle',
        'works_title', 'works_subtitle',
        'services_title', 'process_title',
        'cta_title', 'cta_subtitle',
        'contact_title', 'contact_subtitle',
    ];

    protected $fillable = ['facility_id', 'locale', ...self::FIELDS];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }
}

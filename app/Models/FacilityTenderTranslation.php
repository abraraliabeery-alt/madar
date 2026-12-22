<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityTenderTranslation extends Model
{
    protected $fillable = [
        'facility_tender_id',
        'locale',
        'title',
    ];

    public function facilityTender(): BelongsTo
    {
        return $this->belongsTo(FacilityTender::class);
    }
}

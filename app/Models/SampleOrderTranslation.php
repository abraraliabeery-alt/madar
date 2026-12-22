<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SampleOrderTranslation extends Model
{
    protected $fillable = [
        'sample_order_id',
        'locale',
        'title',
        'description',
    ];

    public function sampleOrder(): BelongsTo
    {
        return $this->belongsTo(SampleOrder::class);
    }
}

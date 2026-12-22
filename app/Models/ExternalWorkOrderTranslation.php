<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalWorkOrderTranslation extends Model
{
    protected $fillable = [
        'external_work_order_id',
        'locale',
        'title',
        'description',
    ];

    public function externalWorkOrder(): BelongsTo
    {
        return $this->belongsTo(ExternalWorkOrder::class);
    }
}

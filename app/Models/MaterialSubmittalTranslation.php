<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialSubmittalTranslation extends Model
{
    protected $fillable = [
        'material_submittal_id',
        'locale',
        'title',
        'description',
        'manufacturer',
    ];

    public function materialSubmittal(): BelongsTo
    {
        return $this->belongsTo(MaterialSubmittal::class);
    }
}

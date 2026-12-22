<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OwnerTranslation extends Model
{
    protected $fillable = [
        'owner_id',
        'locale',
        'name',
        'contact_person',
        'address',
        'notes',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }
}

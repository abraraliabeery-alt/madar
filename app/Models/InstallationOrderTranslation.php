<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallationOrderTranslation extends Model
{
    protected $fillable = [
        'installation_order_id',
        'locale',
        'title',
        'description',
    ];

    public function installationOrder(): BelongsTo
    {
        return $this->belongsTo(InstallationOrder::class);
    }
}

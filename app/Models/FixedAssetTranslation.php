<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixedAssetTranslation extends Model
{
    protected $fillable = ['fixed_asset_id', 'locale', 'name', 'notes'];
}

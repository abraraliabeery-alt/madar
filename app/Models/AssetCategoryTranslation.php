<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetCategoryTranslation extends Model
{
    protected $fillable = ['asset_category_id', 'locale', 'name'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionRecipeTranslation extends Model
{
    protected $fillable = [
        'production_recipe_id',
        'locale',
        'name',
        'notes',
    ];

    public function productionRecipe(): BelongsTo
    {
        return $this->belongsTo(ProductionRecipe::class);
    }
}

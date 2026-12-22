<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionRecipeItem extends Model
{
    protected $fillable = ['production_recipe_id', 'description', 'unit', 'quantity', 'sort'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function recipe()
    {
        return $this->belongsTo(ProductionRecipe::class, 'production_recipe_id');
    }
}

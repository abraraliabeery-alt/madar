<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseTranslation extends Model
{
    protected $table = 'warehouse_translations';

    protected $fillable = ['warehouse_id', 'locale', 'name'];
}

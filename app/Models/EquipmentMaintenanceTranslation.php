<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipmentMaintenanceTranslation extends Model
{
    protected $table = 'equipment_maintenance_translations';

    protected $fillable = ['equipment_maintenance_id', 'locale', 'description'];
}

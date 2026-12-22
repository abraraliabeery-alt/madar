<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** Service or repair of an equipment. */
class EquipmentMaintenance extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'equipment_maintenances';

    protected $fillable = ['facility_id', 'equipment_id', 'type', 'maintenance_date', 'meter_hours', 'cost', 'vat_amount', 'paid_from', 'next_due_date', 'created_by'];

    protected $casts = ['maintenance_date' => 'date', 'next_due_date' => 'date', 'meter_hours' => 'decimal:1', 'cost' => 'decimal:2', 'vat_amount' => 'decimal:2'];

    public function translations()
    {
        return $this->hasMany(EquipmentMaintenanceTranslation::class);
    }

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }
}

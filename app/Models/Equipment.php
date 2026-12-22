<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A machine or piece of plant (معدة / آلية) — owned or rented. */
class Equipment extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\HasCustomFields;
    use TranslatesFields;

    protected $table = 'equipment';

    protected $fillable = ['facility_id', 'code', 'category', 'plate_number', 'ownership', 'hourly_rate', 'status', 'current_product_id', 'meter_hours', 'service_interval_hours', 'purchase_date', 'purchase_cost', 'fixed_asset_id'];

    public function fixedAsset()
    {
        return $this->belongsTo(FixedAsset::class);
    }

    protected $casts = ['hourly_rate' => 'decimal:2', 'meter_hours' => 'decimal:1', 'purchase_date' => 'date', 'purchase_cost' => 'decimal:2'];

    public function translations()
    {
        return $this->hasMany(EquipmentTranslation::class);
    }

    public const CATEGORIES = ['excavator', 'loader', 'crane', 'truck', 'mixer', 'pump', 'generator', 'compactor', 'scaffold', 'other'];
    public const STATUSES = ['available', 'in_use', 'maintenance', 'out_of_service'];

    public function logs()
    {
        return $this->hasMany(EquipmentLog::class);
    }

    public function maintenances()
    {
        return $this->hasMany(EquipmentMaintenance::class);
    }

    public function currentProject()
    {
        return $this->belongsTo(Product::class, 'current_product_id');
    }

    /** Working hours since the last maintenance, against the service interval. */
    public function hoursSinceService(): float
    {
        $last = $this->maintenances()->whereNotNull('meter_hours')->max('meter_hours');
        // Before its first service only the hours worked since it was registered count
        if ($last === null) {
            return round((float) $this->logs()->sum('hours'), 1);
        }

        return round((float) $this->meter_hours - (float) $last, 1);
    }

    public function isServiceDue(): bool
    {
        return $this->service_interval_hours && $this->hoursSinceService() >= (float) $this->service_interval_hours;
    }
}

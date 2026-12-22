<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** Daily site report (التقرير اليومي للموقع). */
class DailyReport extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'daily_reports';

    protected $fillable = ['facility_id', 'product_id', 'submitted_by_facility_id', 'report_date', 'weather', 'temperature', 'work_hours', 'work_stopped', 'status', 'submitted_by', 'approved_by', 'approved_at', 'created_by'];

    protected $casts = ['report_date' => 'date', 'temperature' => 'decimal:1', 'work_hours' => 'decimal:1', 'work_stopped' => 'boolean', 'approved_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(DailyReportTranslation::class);
    }

    public const WEATHER = ['clear', 'cloudy', 'hot', 'rain', 'wind', 'dust'];

    public function labour()
    {
        return $this->hasMany(DailyReportLabour::class);
    }

    public function progress()
    {
        return $this->hasMany(DailyReportProgress::class);
    }

    public function equipmentLogs()
    {
        return $this->hasMany(EquipmentLog::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

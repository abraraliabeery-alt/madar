<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Hours an equipment worked on a project; charged to the project at its hourly rate. */
class EquipmentLog extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'equipment_logs';

    protected $fillable = ['facility_id', 'equipment_id', 'product_id', 'boq_item_id', 'daily_report_id', 'log_date', 'hours', 'idle_hours', 'fuel_litres', 'rate', 'cost', 'operator_employee_id', 'project_cost_entry_id', 'created_by'];

    protected $casts = ['log_date' => 'date', 'hours' => 'decimal:2', 'idle_hours' => 'decimal:2', 'fuel_litres' => 'decimal:2', 'rate' => 'decimal:2', 'cost' => 'decimal:2'];

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }

    public function dailyReport()
    {
        return $this->belongsTo(DailyReport::class);
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

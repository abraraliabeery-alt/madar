<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Manpower line of a daily report: hired labour by trade, or a subcontractor crew. */
class DailyReportLabour extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'daily_report_labour';

    protected $fillable = ['daily_report_id', 'trade', 'subcontract_id', 'boq_item_id', 'workers', 'hours', 'daily_rate', 'cost', 'project_cost_entry_id'];

    protected $casts = ['hours' => 'decimal:2', 'daily_rate' => 'decimal:2', 'cost' => 'decimal:2'];

    public const TRADES = ['labourer', 'mason', 'carpenter', 'steel_fixer', 'electrician', 'plumber', 'painter', 'welder', 'operator', 'driver', 'surveyor', 'foreman', 'other'];

    public function report()
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quantity of a BOQ line executed on the day of a daily report. */
class DailyReportProgress extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'daily_report_progress';

    protected $fillable = ['daily_report_id', 'boq_item_id', 'quantity'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }
}

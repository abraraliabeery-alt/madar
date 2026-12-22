<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use \App\Models\Concerns\Auditable;
    protected $fillable = ['facility_id', 'period', 'status', 'total_gross', 'total_deductions', 'total_net', 'advance_deductions', 'created_by', 'journal_entry_id'];

    protected $casts = [
        'total_gross' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_net' => 'decimal:2',
        'advance_deductions' => 'array',
    ];

    public function items()
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAdvance extends Model
{
    use \App\Models\Concerns\Auditable;
    protected $fillable = [
        'employee_id', 'facility_id', 'amount', 'monthly_deduction',
        'remaining', 'status', 'reason', 'granted_at', 'journal_entry_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'monthly_deduction' => 'decimal:2',
        'remaining' => 'decimal:2',
        'granted_at' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}

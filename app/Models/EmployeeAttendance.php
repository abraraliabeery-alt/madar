<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAttendance extends Model
{
    public const STATUSES = ['present', 'absent', 'leave', 'sick'];

    protected $fillable = ['employee_id', 'facility_id', 'product_id', 'date', 'status', 'hours', 'overtime_hours'];

    protected $casts = [
        'date' => 'date',
        'hours' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

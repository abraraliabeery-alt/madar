<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeTranslation extends Model
{
    protected $fillable = ['employee_id', 'locale', 'name', 'job_title', 'notes'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}

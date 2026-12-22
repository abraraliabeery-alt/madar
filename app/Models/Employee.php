<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use \App\Models\Concerns\Auditable;
    use SoftDeletes, \App\Models\Concerns\HasCustomFields;

    /** Days before expiry when a document counts as "expiring soon". */
    public const EXPIRY_WARNING_DAYS = 60;

    protected $fillable = [
        'facility_id', 'user_id', 'product_id', 'employee_number', 'phone', 'nationality',
        'id_type', 'id_number', 'id_expiry', 'work_permit_number', 'work_permit_expiry',
        'passport_number', 'passport_expiry', 'hire_date', 'gosi_registration_date', 'gosi_law', 'contract_end_date', 'contract_type',
        'basic_salary', 'housing_allowance', 'transport_allowance', 'other_allowance',
        'bank_name', 'iban', 'status', 'termination_date',
    ];

    protected $casts = [
        'id_expiry' => 'date',
        'work_permit_expiry' => 'date',
        'passport_expiry' => 'date',
        'hire_date' => 'date',
        'gosi_registration_date' => 'date',
        'contract_end_date' => 'date',
        'termination_date' => 'date',
        'basic_salary' => 'decimal:2',
        'housing_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'other_allowance' => 'decimal:2',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Current project / site the employee works on. */
    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function translations()
    {
        return $this->hasMany(EmployeeTranslation::class);
    }

    public function attendances()
    {
        return $this->hasMany(EmployeeAttendance::class);
    }

    public function translation($locale = null): ?EmployeeTranslation
    {
        $locale = $locale ?: app()->getLocale();

        return $this->translations->firstWhere('locale', $locale) ?? $this->translations->first();
    }

    public function getNameAttribute(): string
    {
        return $this->translation()?->name ?? ('#' . $this->id);
    }

    public function getJobTitleAttribute(): ?string
    {
        return $this->translation()?->job_title;
    }

    /** Monthly cost: basic + all allowances. */
    public function getMonthlyTotalAttribute(): float
    {
        return (float) $this->basic_salary + (float) $this->housing_allowance
            + (float) $this->transport_allowance + (float) $this->other_allowance;
    }

    /** Cost of one working day, used to charge attendance to a project (month = 30 days). */
    public function getDailyCostAttribute(): float
    {
        return round($this->monthly_total / 30, 2);
    }

    /**
     * Documents that are expired or expire within the warning window:
     * [['key' => 'id'|'work_permit'|'passport', 'date' => Carbon, 'days' => int], ...]
     */
    public function expiringDocuments(int $withinDays = self::EXPIRY_WARNING_DAYS): array
    {
        $out = [];
        foreach (['id' => 'id_expiry', 'work_permit' => 'work_permit_expiry', 'passport' => 'passport_expiry'] as $key => $col) {
            $date = $this->{$col};
            if ($date && $date->lte(now()->addDays($withinDays))) {
                $out[] = ['key' => $key, 'date' => $date, 'days' => (int) now()->startOfDay()->diffInDays($date, false)];
            }
        }

        return $out;
    }

    /**
     * End-of-service gratuity under the Saudi Labor Law (Art. 84/85), on the last
     * basic + housing wage: half a month per year for the first five years, a full
     * month per year after that. On resignation: nothing under 2 years, a third
     * for 2–5 years, two thirds for 5–10 years, full after 10 years.
     */
    public function endOfService(?Carbon $asOf = null, string $reason = 'termination'): array
    {
        $asOf = $asOf ?: ($this->termination_date ?: now());
        if (!$this->hire_date || $asOf->lt($this->hire_date)) {
            return ['years' => 0, 'amount' => 0, 'full_amount' => 0, 'ratio' => 0];
        }

        $years = $this->hire_date->diffInDays($asOf) / 365;
        $wage = (float) $this->basic_salary + (float) $this->housing_allowance;
        $full = $wage / 2 * min($years, 5) + $wage * max(0, $years - 5);

        $ratio = 1;
        if ($reason === 'resignation') {
            $ratio = $years < 2 ? 0 : ($years < 5 ? 1 / 3 : ($years < 10 ? 2 / 3 : 1));
        }

        return [
            'years' => round($years, 2),
            'full_amount' => round($full, 2),
            'ratio' => $ratio,
            'amount' => round($full * $ratio, 2),
        ];
    }

    public function scopeActive($q)
    {
        return $q->where('status', '!=', 'terminated');
    }
}

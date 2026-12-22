<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** مرحلة في الجدول الزمني للمشروع. */
class ProjectPhase extends Model
{
    use TranslatesFields;

    protected $fillable = ['facility_id', 'product_id', 'assigned_facility_id', 'start_date', 'end_date', 'progress', 'weight', 'sort'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public function translations()
    {
        return $this->hasMany(ProjectPhaseTranslation::class);
    }

    /** Where the phase should be today if work ran evenly between its dates (0–100). */
    public function getPlannedProgressAttribute(): int
    {
        if (!$this->start_date || !$this->end_date || now()->lt($this->start_date)) {
            return 0;
        }
        if (now()->gte($this->end_date)) {
            return 100;
        }
        $total = max(1, $this->start_date->diffInDays($this->end_date));

        return (int) round($this->start_date->diffInDays(now()) / $total * 100);
    }

    /** Behind plan by 10 points or more. */
    public function getIsLateAttribute(): bool
    {
        return $this->progress < 100 && $this->planned_progress - $this->progress >= 10;
    }
}

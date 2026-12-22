<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** Safety incident or near miss on a site (حادث / حادث وشيك). */
class SafetyIncident extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'safety_incidents';

    protected $fillable = ['facility_id', 'product_id', 'submitted_by_facility_id', 'number', 'occurred_at', 'type', 'severity', 'injured_count', 'lost_days', 'status', 'closed_at', 'reported_by'];

    protected $casts = ['occurred_at' => 'datetime', 'closed_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(SafetyIncidentTranslation::class);
    }

    public const TYPES = ['near_miss', 'first_aid', 'medical', 'lost_time', 'property_damage', 'environmental', 'fatality'];
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public function getRefAttribute(): string
    {
        return 'INC-' . str_pad((string) $this->number, 4, '0', STR_PAD_LEFT);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

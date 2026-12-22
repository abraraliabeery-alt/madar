<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** طلب استيضاح فني (RFI) بين شركتين في مشروع: رقم تسلسلي، موعد رد، وحالة. */
class WorkspaceRfi extends Model
{
    use \App\Models\Concerns\Auditable, \App\Models\Concerns\TranslatesFields;
    use \App\Models\Concerns\HasCustomFields;

    /** The company that wrote the record: its custom fields apply. */
    public function getFacilityIdAttribute(): ?int
    {
        return $this->from_facility_id ? (int) $this->from_facility_id : null;
    }

    protected $fillable = ['product_id', 'seq', 'number', 'from_facility_id', 'to_facility_id', 'subject', 'question', 'answer', 'discipline', 'priority', 'status', 'due_date', 'created_by', 'answered_by', 'answered_at', 'closed_at'];

    protected $casts = ['due_date' => 'date', 'answered_at' => 'datetime', 'closed_at' => 'datetime'];

    public static function statusLabels(): array
    {
        return ['open' => __('مفتوح'), 'answered' => __('تم الرد'), 'closed' => __('مغلق')];
    }

    public static function priorityLabels(): array
    {
        return ['low' => __('منخفضة'), 'normal' => __('عادية'), 'high' => __('عالية'), 'urgent' => __('عاجلة')];
    }

    public function fromFacility()
    {
        return $this->belongsTo(Facility::class, 'from_facility_id');
    }

    public function toFacility()
    {
        return $this->belongsTo(Facility::class, 'to_facility_id');
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status === 'open' && $this->due_date && $this->due_date->lt(today());
    }

    public function translations()
    {
        return $this->hasMany(WorkspaceRfiTranslation::class);
    }
}

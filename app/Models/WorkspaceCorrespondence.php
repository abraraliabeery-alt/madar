<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** مراسلة رسمية بين شركات المشروع: خطاب، إحالة مستندات، تعليمات، إشعار. */
class WorkspaceCorrespondence extends Model
{
    use \App\Models\Concerns\Auditable, \App\Models\Concerns\TranslatesFields;
    use \App\Models\Concerns\HasCustomFields;

    /** The company that wrote the record: its custom fields apply. */
    public function getFacilityIdAttribute(): ?int
    {
        return $this->from_facility_id ? (int) $this->from_facility_id : null;
    }

    public const PREFIX = ['letter' => 'LTR', 'transmittal' => 'TRN', 'instruction' => 'SI', 'notice' => 'NTC'];

    protected $fillable = ['product_id', 'type', 'seq', 'number', 'from_facility_id', 'to_facility_id', 'reply_to_id', 'subject', 'body', 'status', 'response_due', 'created_by', 'acknowledged_by', 'acknowledged_at'];

    protected $casts = ['response_due' => 'date', 'acknowledged_at' => 'datetime'];

    public static function typeLabels(): array
    {
        return ['letter' => __('خطاب'), 'transmittal' => __('إحالة مستندات'), 'instruction' => __('تعليمات موقع'), 'notice' => __('إشعار')];
    }

    public static function statusLabels(): array
    {
        return ['sent' => __('مرسل'), 'acknowledged' => __('تم الاستلام'), 'closed' => __('مغلق')];
    }

    public function fromFacility()
    {
        return $this->belongsTo(Facility::class, 'from_facility_id');
    }

    public function toFacility()
    {
        return $this->belongsTo(Facility::class, 'to_facility_id');
    }

    public function replyTo()
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function translations()
    {
        return $this->hasMany(WorkspaceCorrespondenceTranslation::class);
    }
}

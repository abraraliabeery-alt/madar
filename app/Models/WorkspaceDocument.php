<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** مستند مشترك في مساحة المشروع بإصداراته (مخططات، اعتمادات مواد، شهادات). */
class WorkspaceDocument extends Model
{
    use \App\Models\Concerns\Auditable, \App\Models\Concerns\TranslatesFields;
    use \App\Models\Concerns\HasCustomFields;

    /** The company that wrote the record: its custom fields apply. */
    public function getFacilityIdAttribute(): ?int
    {
        return $this->owner_facility_id ? (int) $this->owner_facility_id : null;
    }

    protected $fillable = ['product_id', 'owner_facility_id', 'code', 'title', 'discipline', 'visibility', 'attachable_type', 'attachable_id', 'current_revision', 'created_by'];

    public function revisions()
    {
        return $this->hasMany(WorkspaceDocumentRevision::class)->orderByDesc('revision');
    }

    public function latest()
    {
        return $this->hasOne(WorkspaceDocumentRevision::class)->latestOfMany('revision');
    }

    public function owner()
    {
        return $this->belongsTo(Facility::class, 'owner_facility_id');
    }

    public function translations()
    {
        return $this->hasMany(WorkspaceDocumentTranslation::class);
    }
}

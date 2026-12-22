<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** إصدار من مستند مشترك مع حالة مراجعته. */
class WorkspaceDocumentRevision extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['workspace_document_id', 'revision', 'path', 'original_name', 'mime_type', 'size_bytes', 'note', 'status', 'review_note', 'uploaded_by_facility_id', 'uploaded_by', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public static function statusLabels(): array
    {
        return ['for_review' => __('للمراجعة'), 'approved' => __('معتمد'), 'rejected' => __('مرفوض'), 'superseded' => __('مستبدل بإصدار أحدث')];
    }

    public function document()
    {
        return $this->belongsTo(WorkspaceDocument::class, 'workspace_document_id');
    }
}

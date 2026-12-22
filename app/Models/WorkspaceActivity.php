<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** سجل نشاط مساحة المشروع: من فعل ماذا ومتى (لا يعدل ولا يحذف من الواجهة). */
class WorkspaceActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'facility_id', 'user_id', 'subject_type', 'subject_id', 'action', 'details'];

    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

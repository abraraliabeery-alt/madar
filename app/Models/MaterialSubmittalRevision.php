<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One revision (Rev 0, Rev 1 …) of a material submittal, with its files and review result. */
class MaterialSubmittalRevision extends Model
{
    protected $fillable = ['material_submittal_id', 'revision', 'status', 'note', 'review_note', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'revision' => 'integer'];

    public function submittal()
    {
        return $this->belongsTo(MaterialSubmittal::class, 'material_submittal_id');
    }

    public function files()
    {
        return $this->hasMany(MaterialSubmittalFile::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

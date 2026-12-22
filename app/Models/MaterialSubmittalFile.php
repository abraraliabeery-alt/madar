<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A file attached to one revision of a material submittal (stored on the private "local" disk). */
class MaterialSubmittalFile extends Model
{
    protected $fillable = ['material_submittal_revision_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    public function revision()
    {
        return $this->belongsTo(MaterialSubmittalRevision::class, 'material_submittal_revision_id');
    }
}

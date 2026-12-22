<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceCorrespondenceTranslation extends Model
{
    protected $fillable = [
        'workspace_correspondence_id',
        'locale',
        'subject',
        'body',
    ];

    public function workspaceCorrespondence(): BelongsTo
    {
        return $this->belongsTo(WorkspaceCorrespondence::class);
    }
}

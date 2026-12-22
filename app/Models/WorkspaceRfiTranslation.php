<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceRfiTranslation extends Model
{
    protected $fillable = [
        'workspace_rfi_id',
        'locale',
        'subject',
        'question',
        'answer',
    ];

    public function workspaceRfi(): BelongsTo
    {
        return $this->belongsTo(WorkspaceRfi::class);
    }
}

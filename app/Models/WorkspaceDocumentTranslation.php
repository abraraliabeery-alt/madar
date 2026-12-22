<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceDocumentTranslation extends Model
{
    protected $fillable = [
        'workspace_document_id',
        'locale',
        'title',
    ];

    public function workspaceDocument(): BelongsTo
    {
        return $this->belongsTo(WorkspaceDocument::class);
    }
}

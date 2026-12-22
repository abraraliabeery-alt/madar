<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The most a job role may approve alone, per document type (see App\Support\ApprovalChain). */
class ApprovalLimit extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'role_id', 'document_type', 'max_amount'];

    protected $casts = ['max_amount' => 'decimal:2'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }
}

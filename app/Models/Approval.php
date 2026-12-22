<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Approval extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'approvable_type', 'approvable_id', 'requested_by',
        'decided_by', 'type', 'amount', 'status', 'notes', 'payload', 'steps', 'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'amount' => 'decimal:2',
        'payload' => 'array',
        'steps' => 'array',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function auditFacilityId(): ?int
    {
        return $this->facility_id ? (int) $this->facility_id : ((int) ($this->approvable?->facility_id ?? 0) ?: null);
    }
}

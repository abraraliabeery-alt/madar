<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Read-only view of the audit trail (rows are written by App\Support\AuditTrail). */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function save(array $options = [])
    {
        throw new \LogicException('The audit trail is append-only.');
    }

    public function delete()
    {
        throw new \LogicException('The audit trail is append-only.');
    }
}

<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'integration_connection_id', 'facility_id', 'provider', 'direction', 'action', 'status', 'http_code',
        'duration_ms', 'attempts', 'request_summary', 'response_summary', 'error', 'correlation_id', 'created_at',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function connection()
    {
        return $this->belongsTo(IntegrationConnection::class, 'integration_connection_id');
    }
}

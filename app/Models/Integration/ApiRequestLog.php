<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;

class ApiRequestLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['api_key_id', 'facility_id', 'method', 'route', 'status', 'duration_ms', 'ip', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}

<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;

class ApiIdempotencyKey extends Model
{
    protected $fillable = ['api_key_id', 'idempotency_key', 'request_hash', 'status', 'response_body'];
}

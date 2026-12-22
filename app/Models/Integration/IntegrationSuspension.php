<?php

namespace App\Models\Integration;

use App\Models\Facility;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Platform admin switched off this company's integration API access. */
class IntegrationSuspension extends Model
{
    protected $fillable = ['facility_id', 'reason', 'suspended_by'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function suspender()
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }
}

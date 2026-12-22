<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SafetyIncidentTranslation extends Model
{
    protected $table = 'safety_incident_translations';

    protected $fillable = ['safety_incident_id', 'locale', 'title', 'description', 'root_cause', 'corrective_action'];
}

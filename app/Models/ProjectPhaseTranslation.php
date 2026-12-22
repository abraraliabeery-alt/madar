<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectPhaseTranslation extends Model
{
    protected $fillable = ['project_phase_id', 'locale', 'name'];
}

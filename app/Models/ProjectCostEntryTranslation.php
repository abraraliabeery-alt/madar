<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectCostEntryTranslation extends Model
{
    protected $fillable = ['project_cost_entry_id', 'locale', 'description'];
}

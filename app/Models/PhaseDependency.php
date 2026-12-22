<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Logic link between two schedule phases (finish-to-start or start-to-start, with lag). */
class PhaseDependency extends Model
{

    protected $table = 'phase_dependencies';

    protected $fillable = ['phase_id', 'predecessor_id', 'type', 'lag_days'];
}

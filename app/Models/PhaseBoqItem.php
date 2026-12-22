<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A BOQ line executed in a schedule phase. */
class PhaseBoqItem extends Model
{

    protected $table = 'phase_boq_items';

    protected $fillable = ['phase_id', 'boq_item_id'];
}

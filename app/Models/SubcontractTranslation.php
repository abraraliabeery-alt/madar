<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubcontractTranslation extends Model
{
    protected $fillable = ['subcontract_id', 'locale', 'subcontractor_name', 'scope', 'notes'];
}

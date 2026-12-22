<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NcrTranslation extends Model
{
    protected $table = 'ncr_translations';

    protected $fillable = ['ncr_id', 'locale', 'title', 'description', 'root_cause', 'corrective_action'];
}

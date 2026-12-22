<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubcontractGuaranteeTranslation extends Model
{
    protected $table = 'subcontract_guarantee_translations';

    protected $fillable = ['subcontract_guarantee_id', 'locale', 'notes'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessActivityTranslation extends Model
{
    protected $fillable = ['business_activity_id', 'locale', 'name', 'description'];

    public function activity()
    {
        return $this->belongsTo(BusinessActivity::class, 'business_activity_id');
    }
}

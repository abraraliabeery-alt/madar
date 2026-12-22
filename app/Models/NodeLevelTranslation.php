<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NodeLevelTranslation extends Model
{
    protected $fillable = ['node_level_id', 'locale', 'name', 'plural_name'];

    public function level()
    {
        return $this->belongsTo(NodeLevel::class, 'node_level_id');
    }
}

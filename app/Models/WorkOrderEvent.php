<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['work_order_id', 'action', 'from_status', 'to_status', 'user_id', 'note'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

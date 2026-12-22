<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteVisit extends Model
{
    protected $fillable = [
        'facility_id', 'product_id', 'task_id', 'user_id',
        'planned_at', 'check_in_at', 'check_in_lat', 'check_in_lng',
        'check_out_at', 'check_out_lat', 'check_out_lng',
        'status', 'notes', 'report',
    ];

    protected $casts = [
        'planned_at' => 'datetime',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
    ];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePlanned($query)
    {
        return $query->where('status', 'planned');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'checked_in');
    }
}

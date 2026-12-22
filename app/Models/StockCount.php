<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Physical stock count of a warehouse (جرد فعلي). */
class StockCount extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'stock_counts';

    protected $fillable = ['facility_id', 'warehouse_id', 'count_date', 'status', 'created_by', 'posted_by', 'posted_at'];

    protected $casts = ['count_date' => 'date', 'posted_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(StockCountLine::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}

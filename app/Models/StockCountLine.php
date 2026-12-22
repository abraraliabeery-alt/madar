<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One item of a stock count. */
class StockCountLine extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'stock_count_lines';

    protected $fillable = ['stock_count_id', 'description', 'unit', 'system_qty', 'counted_qty', 'unit_cost'];

    protected $casts = ['system_qty' => 'decimal:3', 'counted_qty' => 'decimal:3', 'unit_cost' => 'decimal:4'];

    public function getDifferenceAttribute(): ?float
    {
        return $this->counted_qty === null ? null : round((float) $this->counted_qty - (float) $this->system_qty, 3);
    }
}

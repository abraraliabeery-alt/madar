<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Estimated cost of one BOQ line, split by cost family (الميزانية التقديرية للبند). */
class BoqItemBudget extends Model
{
    use \App\Models\Concerns\Auditable;

    public const TYPES = ['materials', 'labour', 'equipment', 'subcontract', 'other'];

    protected $fillable = ['facility_id', 'product_id', 'boq_item_id', 'materials', 'labour', 'equipment', 'subcontract', 'other'];

    protected $casts = ['materials' => 'decimal:2', 'labour' => 'decimal:2', 'equipment' => 'decimal:2', 'subcontract' => 'decimal:2', 'other' => 'decimal:2'];

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }

    public function getTotalAttribute(): float
    {
        return round(collect(self::TYPES)->sum(fn ($t) => (float) $this->{$t}), 2);
    }
}

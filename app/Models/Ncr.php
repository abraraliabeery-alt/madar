<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** Non-conformance report (تقرير عدم مطابقة). */
class Ncr extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'ncrs';

    protected $fillable = ['facility_id', 'product_id', 'number', 'inspection_id', 'boq_item_id', 'subcontract_id', 'raised_date', 'due_date', 'severity', 'status', 'closed_at', 'raised_by', 'closed_by'];

    protected $casts = ['raised_date' => 'date', 'due_date' => 'date', 'closed_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(NcrTranslation::class);
    }

    public function getRefAttribute(): string
    {
        return "NCR-" . str_pad((string) $this->number, 4, "0", STR_PAD_LEFT);
    }

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'closed' && $this->due_date && $this->due_date->lt(today());
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/**
 * A cost recorded against a project (تكلفة مباشرة على المشروع), optionally on one BOQ line.
 * kind "direct" is a new cost; kind "allocation" only assigns part of a cost that is already
 * counted (a purchase order, attendance, a subcontract) to a BOQ line, so it never adds to the total.
 */
class ProjectCostEntry extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    public const TYPES = ['materials', 'labour', 'equipment', 'subcontract', 'other'];

    protected $fillable = ['facility_id', 'product_id', 'boq_item_id', 'cost_type', 'kind', 'entry_date', 'quantity', 'amount', 'paid_from', 'source_type', 'source_id', 'created_by'];

    protected $casts = ['entry_date' => 'date', 'amount' => 'decimal:2', 'quantity' => 'decimal:3'];

    public function translations()
    {
        return $this->hasMany(ProjectCostEntryTranslation::class);
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }

    public static function typeLabels(): array
    {
        return [
            'materials' => __('مواد'),
            'labour' => __('عمالة'),
            'equipment' => __('معدات'),
            'subcontract' => __('مقاولو باطن'),
            'other' => __('أخرى'),
        ];
    }
}

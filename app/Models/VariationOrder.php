<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** أمر تغيير: adds / omits BOQ lines and changes the contract value once approved. */
class VariationOrder extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $fillable = ['facility_id', 'product_id', 'contract_id', 'subcontract_id', 'number', 'status', 'amount', 'time_impact_days', 'approved_at', 'created_by', 'acceptance_status', 'responded_by', 'responded_at', 'response_note'];

    protected $casts = ['amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(VariationOrderTranslation::class);
    }

    public function items()
    {
        return $this->hasMany(BoqItem::class);
    }

    public function recalc(): self
    {
        $this->amount = round($this->items()->get()->sum(fn ($i) => $i->total), 2);
        $this->save();

        return $this;
    }
}

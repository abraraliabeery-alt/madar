<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A claim for time (extension of time) and/or money: ours against the client, or a subcontractor's against us. */
class ContractClaim extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'contract_claims';

    protected $fillable = ['facility_id', 'product_id', 'contract_id', 'subcontract_id', 'party', 'number', 'type', 'event_date', 'submitted_date', 'claimed_days', 'claimed_amount', 'approved_days', 'approved_amount', 'status', 'decided_at', 'decided_by', 'variation_order_id', 'created_by'];

    protected $casts = ['event_date' => 'date', 'submitted_date' => 'date', 'claimed_amount' => 'decimal:2', 'approved_amount' => 'decimal:2', 'decided_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(ContractClaimTranslation::class);
    }

    public const STATUSES = ['draft', 'submitted', 'approved', 'partial', 'rejected', 'withdrawn'];

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function variationOrder()
    {
        return $this->belongsTo(VariationOrder::class);
    }

    public function getRefAttribute(): string
    {
        return ($this->party === 'client' ? 'CLM-' : 'SCL-') . str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }

    public function getIsDecidedAttribute(): bool
    {
        return in_array($this->status, ['approved', 'partial', 'rejected', 'withdrawn'], true);
    }
}

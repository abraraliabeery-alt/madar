<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A bank guarantee we hold from a subcontractor. */
class SubcontractGuarantee extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'subcontract_guarantees';

    protected $fillable = ['facility_id', 'subcontract_id', 'type', 'bank_name', 'guarantee_number', 'amount', 'issue_date', 'expiry_date', 'status', 'returned_at', 'claimed_at', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'issue_date' => 'date', 'expiry_date' => 'date', 'returned_at' => 'datetime', 'claimed_at' => 'datetime'];

    public function translations()
    {
        return $this->hasMany(SubcontractGuaranteeTranslation::class);
    }

    public const TYPES = ['performance', 'advance_payment', 'retention', 'warranty', 'other'];

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function getExpiresSoonAttribute(): bool
    {
        return $this->status === 'held' && $this->expiry_date && $this->expiry_date->lte(today()->addDays(30));
    }
}

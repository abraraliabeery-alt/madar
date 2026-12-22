<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Delay penalty terms of a contract (imposed on us) or a subcontract (imposed by us). */
class DelayTerm extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'delay_terms';

    protected $fillable = ['facility_id', 'product_id', 'party', 'contract_id', 'subcontract_id', 'completion_date', 'actual_completion_date', 'rate_type', 'rate', 'cap_percent', 'base_amount'];

    protected $casts = ['completion_date' => 'date', 'actual_completion_date' => 'date', 'rate' => 'decimal:4', 'cap_percent' => 'decimal:2', 'base_amount' => 'decimal:2'];

    public function penalties()
    {
        return $this->hasMany(DelayPenalty::class);
    }

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }
}

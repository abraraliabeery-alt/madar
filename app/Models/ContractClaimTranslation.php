<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractClaimTranslation extends Model
{
    protected $table = 'contract_claim_translations';

    protected $fillable = ['contract_claim_id', 'locale', 'title', 'description', 'basis', 'decision_notes'];
}

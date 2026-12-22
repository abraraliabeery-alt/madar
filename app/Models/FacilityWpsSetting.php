<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A company's wage-protection (WPS / Mudad) settings. */
class FacilityWpsSetting extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'mol_establishment_number', 'mudad_establishment_id', 'cr_number', 'bank_name', 'iban', 'updated_by'];

    public static function for(int $facilityId): self
    {
        return self::firstOrNew(['facility_id' => $facilityId]);
    }
}

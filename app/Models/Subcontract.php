<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** عقد مقاول باطن على مشروع. */
class Subcontract extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields, \App\Models\Concerns\HasCustomFields;

    protected $fillable = ['facility_id', 'product_id', 'boq_item_id', 'subcontractor_facility_id', 'phone', 'value', 'retention_rate', 'start_date', 'end_date', 'status', 'acceptance_status', 'responded_by', 'responded_at', 'response_note'];

    protected $casts = ['value' => 'decimal:2', 'retention_rate' => 'decimal:2', 'start_date' => 'date', 'end_date' => 'date'];

    public function translations()
    {
        return $this->hasMany(SubcontractTranslation::class);
    }

    public function certificates()
    {
        return $this->hasMany(PaymentCertificate::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

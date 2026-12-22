<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One step of the retention release schedule (e.g. 50% at provisional handover, 50% at final handover). */
class RetentionReleasePlan extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'retention_release_plans';

    protected $fillable = ['facility_id', 'product_id', 'party', 'subcontract_id', 'contract_id', 'milestone', 'percent', 'due_date', 'status', 'payment_certificate_id', 'released_at'];

    protected $casts = ['percent' => 'decimal:2', 'due_date' => 'date', 'released_at' => 'datetime'];

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function certificate()
    {
        return $this->belongsTo(PaymentCertificate::class, 'payment_certificate_id');
    }
}

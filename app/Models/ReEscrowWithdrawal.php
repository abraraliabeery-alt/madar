<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** سحب من حساب ضمان وافي مقابل شهادة إنجاز من الاستشاري. */
class ReEscrowWithdrawal extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'product_id', 'withdrawal_date', 'amount', 'certified_percent', 'certificate_number', 'consultant_name', 'purpose', 'journal_entry_id', 'created_by'];

    protected $casts = ['withdrawal_date' => 'date', 'amount' => 'decimal:2', 'certified_percent' => 'decimal:2'];

    public function project()
    {
        return $this->belongsTo(ReProject::class, 'product_id', 'product_id');
    }
}

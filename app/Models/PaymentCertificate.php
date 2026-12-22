<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * مستخلص: to the client (from the BOQ quantities executed) or from a
 * subcontractor (by % complete), with retention held back; a
 * "retention_release" certificate pays the held retention out later.
 */
class PaymentCertificate extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\HasCustomFields;

    protected $fillable = [
        'facility_id', 'product_id', 'party', 'contract_id', 'subcontract_id', 'kind', 'number',
        'period_from', 'period_to', 'cumulative_percent', 'gross_to_date', 'previous_gross', 'gross_this',
        'retention_rate', 'retention_amount', 'advance_recovery', 'net_amount', 'status', 'invoice_id', 'approved_at', 'created_by',
        'submitted_by_facility_id', 'submitted_at', 'review_status', 'review_note', 'reviewed_by', 'journal_entry_id', 'counterpart_journal_id', 'counterpart_invoice_id',
    ];

    protected $casts = [
        'period_from' => 'date', 'period_to' => 'date', 'approved_at' => 'datetime',
        'cumulative_percent' => 'decimal:2', 'gross_to_date' => 'decimal:2', 'previous_gross' => 'decimal:2',
        'gross_this' => 'decimal:2', 'retention_rate' => 'decimal:2', 'retention_amount' => 'decimal:2', 'advance_recovery' => 'decimal:2', 'net_amount' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(PaymentCertificateItem::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }
}

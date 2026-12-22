<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentCertificateItem extends Model
{
    protected $fillable = ['payment_certificate_id', 'boq_item_id', 'previous_qty', 'cumulative_qty', 'this_qty', 'unit_rate', 'amount_this'];

    protected $casts = ['previous_qty' => 'decimal:3', 'cumulative_qty' => 'decimal:3', 'this_qty' => 'decimal:3', 'unit_rate' => 'decimal:2', 'amount_this' => 'decimal:2'];

    public function certificate()
    {
        return $this->belongsTo(PaymentCertificate::class, 'payment_certificate_id');
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** إقرار ضريبة قيمة مضافة مقدم (لقطة من خانات نموذج زاتكا وقت التقديم). */
class VatReturn extends Model
{
    protected $fillable = ['facility_id', 'period_from', 'period_to', 'figures', 'net_vat', 'status', 'filed_at', 'zatca_reference', 'created_by'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'figures' => 'array', 'net_vat' => 'decimal:2', 'filed_at' => 'datetime'];
}

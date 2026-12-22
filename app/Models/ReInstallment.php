<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** قسط من خطة سداد عقد بيع وحدة. */
class ReInstallment extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['re_sale_id', 'seq', 'due_date', 'due_at_percent', 'stage_reached_at', 'amount', 'paid_amount', 'status'];

    protected $casts = ['due_date' => 'date', 'stage_reached_at' => 'date', 'due_at_percent' => 'decimal:2', 'amount' => 'decimal:2', 'paid_amount' => 'decimal:2'];

    public function sale()
    {
        return $this->belongsTo(ReSale::class, 're_sale_id');
    }
}

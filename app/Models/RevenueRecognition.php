<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One percentage-of-completion run for a project (الاعتراف بالإيراد حسب نسبة الإنجاز). */
class RevenueRecognition extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'product_id', 'as_of_date', 'method', 'contract_value', 'estimated_cost', 'cost_to_date',
        'percent', 'earned_to_date', 'billed_to_date', 'position', 'loss_provision', 'status', 'created_by',
    ];

    protected $casts = [
        'as_of_date' => 'date', 'contract_value' => 'decimal:2', 'estimated_cost' => 'decimal:2', 'cost_to_date' => 'decimal:2',
        'percent' => 'decimal:3', 'earned_to_date' => 'decimal:2', 'billed_to_date' => 'decimal:2', 'position' => 'decimal:2',
        'loss_provision' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

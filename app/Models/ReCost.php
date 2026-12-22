<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تكلفة مرسملة على مشروع التطوير (أرض، تطوير، تمويل، أخرى). */
class ReCost extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'product_id', 'cost_type', 'amount', 'entry_date', 'description', 'credit_account', 'journal_entry_id', 'created_by'];

    protected $casts = ['entry_date' => 'date', 'amount' => 'decimal:2'];

    public static function typeLabels(): array
    {
        return ['land' => __('أرض'), 'development' => __('تطوير وإنشاء'), 'borrowing' => __('تكاليف اقتراض مرسملة'), 'other' => __('أخرى')];
    }

    public function project()
    {
        return $this->belongsTo(ReProject::class, 'product_id', 'product_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** عقد بيع وحدة عقارية لمشتر: الإيراد (IFRS 15) وضريبة التصرفات العقارية 5%. */
class ReSale extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\HasCustomFields;

    protected $fillable = [
        'facility_id', 'product_id', 'unit_product_id', 'contract_number', 'buyer_user_id', 'buyer_name', 'buyer_id_number', 'buyer_phone', 'buyer_is_citizen',
        'first_home', 'sale_date', 'price', 'down_payment', 'status', 'revenue_method', 'rett_rate', 'rett_exemption', 'rett_amount',
        'rett_borne_by', 'rett_paid_at', 'collected', 'revenue_recognized', 'cost_recognized', 'handed_over_at', 'cancelled_at', 'cancellation_reason', 'refunded_amount', 'forfeited_amount', 'created_by',
    ];

    protected $casts = [
        'buyer_is_citizen' => 'boolean', 'first_home' => 'boolean', 'sale_date' => 'date', 'rett_paid_at' => 'date', 'handed_over_at' => 'date', 'cancelled_at' => 'date',
        'price' => 'decimal:2', 'down_payment' => 'decimal:2', 'rett_rate' => 'decimal:2', 'rett_exemption' => 'decimal:2', 'rett_amount' => 'decimal:2',
        'collected' => 'decimal:2', 'revenue_recognized' => 'decimal:2', 'cost_recognized' => 'decimal:2',
    ];

    public static function statusLabels(): array
    {
        return ['reserved' => __('حجز'), 'contracted' => __('متعاقد'), 'handed_over' => __('مسلمة'), 'cancelled' => __('ملغاة')];
    }

    public function project()
    {
        return $this->belongsTo(ReProject::class, 'product_id', 'product_id');
    }

    public function unit()
    {
        return $this->belongsTo(ReUnit::class, 'unit_product_id', 'unit_product_id');
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    public function installments()
    {
        return $this->hasMany(ReInstallment::class)->orderBy('seq');
    }

    public function collections()
    {
        return $this->hasMany(ReCollection::class);
    }

    /** Balance still owed on the price. */
    public function getOutstandingAttribute(): float
    {
        return round((float) $this->price - (float) $this->collected, 2);
    }
}

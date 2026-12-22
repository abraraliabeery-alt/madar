<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Financial profile of a development project. The project itself is a Product (category re_development_project);
 * its descriptive data (Wafi licence, consultant, escrow bank and IBAN, land area, expected completion...) are that
 * category's attributes. Only what the books need is kept here.
 */
class ReProject extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'product_id', 'cost_center_id', 'code', 'status', 'revenue_method', 'allocation_basis', 'completion_percent',
        'estimated_total_cost', 'completed_at', 'transferred_to_finished', 'is_off_plan', 'escrow_account_code',
        'escrow_retention_percent', 'certified_percent', 'created_by',
    ];

    protected $casts = [
        'is_off_plan' => 'boolean', 'completed_at' => 'date',
        'completion_percent' => 'decimal:2', 'estimated_total_cost' => 'decimal:2', 'transferred_to_finished' => 'decimal:2',
        'escrow_retention_percent' => 'decimal:2', 'certified_percent' => 'decimal:2',
    ];

    public static function statusLabels(): array
    {
        return ['planning' => __('تخطيط'), 'under_construction' => __('تحت الإنشاء'), 'completed' => __('مكتمل')];
    }

    public static function revenueMethodLabels(): array
    {
        return ['point_in_time' => __('عند التسليم'), 'over_time' => __('على مدى الإنجاز (IFRS 15)')];
    }

    public function getRouteKeyName(): string
    {
        return 'product_id';
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function units()
    {
        return $this->hasMany(ReUnit::class, 'product_id', 'product_id');
    }

    public function costs()
    {
        return $this->hasMany(ReCost::class, 'product_id', 'product_id');
    }

    public function sales()
    {
        return $this->hasMany(ReSale::class, 'product_id', 'product_id');
    }

    public function withdrawals()
    {
        return $this->hasMany(ReEscrowWithdrawal::class, 'product_id', 'product_id');
    }

    public function loans()
    {
        return $this->hasMany(ReLoan::class, 'product_id', 'product_id');
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function getNameAttribute(): string
    {
        return ($this->product?->title) ?: $this->code;
    }

    /** A descriptive field of the project (a product attribute), e.g. wafi_license_number. */
    public function attr(string $key): ?string
    {
        return $this->product ? \App\Services\RealEstateCatalog::value($this->product, $key) : null;
    }

    public function getWafiLicenseNumberAttribute(): ?string
    {
        return $this->attr('wafi_license_number');
    }

    public function getConsultantNameAttribute(): ?string
    {
        return $this->attr('consultant_name');
    }

    public function getEscrowIbanAttribute(): ?string
    {
        return $this->attr('escrow_iban');
    }
}

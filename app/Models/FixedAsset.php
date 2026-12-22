<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** أصل ثابت (IAS 16): التكلفة، الإهلاك المتراكم، القيمة الدفترية، والاستبعاد. */
class FixedAsset extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\HasCustomFields;
    use TranslatesFields, SoftDeletes;

    public const METHODS = ['straight_line', 'declining_balance'];

    protected $fillable = [
        'facility_id', 'asset_category_id', 'asset_number', 'serial_number', 'acquisition_date', 'depreciation_start', 'cost', 'residual_value',
        'useful_life_months', 'method', 'declining_factor', 'opening_accumulated', 'accumulated_depreciation', 'cost_center_id', 'product_id',
        'branch_id', 'funding_account', 'status', 'disposed_at', 'disposal_proceeds', 'disposal_gain_loss', 'acquisition_journal_id',
        'disposal_journal_id', 'created_by',
    ];

    protected $casts = [
        'acquisition_date' => 'date', 'depreciation_start' => 'date', 'disposed_at' => 'date',
        'cost' => 'decimal:2', 'residual_value' => 'decimal:2', 'declining_factor' => 'decimal:2', 'opening_accumulated' => 'decimal:2',
        'accumulated_depreciation' => 'decimal:2', 'disposal_proceeds' => 'decimal:2', 'disposal_gain_loss' => 'decimal:2',
    ];

    public static function methodLabels(): array
    {
        return ['straight_line' => __('القسط الثابت'), 'declining_balance' => __('القسط المتناقص')];
    }

    public static function statusLabels(): array
    {
        return ['active' => __('قيد الاستخدام'), 'fully_depreciated' => __('مهلك بالكامل'), 'disposed' => __('مستبعد')];
    }

    public function translations()
    {
        return $this->hasMany(FixedAssetTranslation::class);
    }

    public function category()
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function depreciations()
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function equipment()
    {
        return $this->hasOne(Equipment::class);
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function getBookValueAttribute(): float
    {
        return round((float) $this->cost - (float) $this->accumulated_depreciation, 2);
    }
}

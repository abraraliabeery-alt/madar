<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One month's depreciation of one asset (posted in the monthly run). */
class AssetDepreciation extends Model
{
    protected $fillable = ['facility_id', 'fixed_asset_id', 'period', 'amount', 'book_value_after', 'journal_entry_id'];

    protected $casts = ['amount' => 'decimal:2', 'book_value_after' => 'decimal:2'];

    public function asset()
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }
}

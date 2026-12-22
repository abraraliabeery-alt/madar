<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/** A petty cash fund held by a custodian (عهدة نقدية), usually a site engineer. */
class PettyCashFund extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields;

    protected $table = 'petty_cash_funds';

    protected $fillable = ['facility_id', 'product_id', 'custodian_user_id', 'limit_amount', 'status'];

    protected $casts = ['limit_amount' => 'decimal:2'];

    public function translations()
    {
        return $this->hasMany(PettyCashFundTranslation::class);
    }

    public function transactions()
    {
        return $this->hasMany(PettyCashTransaction::class);
    }

    public function custodian()
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}

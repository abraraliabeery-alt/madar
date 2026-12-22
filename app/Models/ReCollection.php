<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تحصيل من مشتري (ثمن الوحدة أو ضريبة التصرفات العقارية). */
class ReCollection extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 're_sale_id', 'kind', 'collection_date', 'amount', 'account_code', 'reference', 'journal_entry_id', 'created_by'];

    protected $casts = ['collection_date' => 'date', 'amount' => 'decimal:2'];

    public function sale()
    {
        return $this->belongsTo(ReSale::class, 're_sale_id');
    }
}

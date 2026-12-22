<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer's request for a price on a factory or supplier product. Contact details are shown to the admin only. */
class MaterialQuoteRequest extends Model
{
    protected $fillable = ['product_id', 'facility_id', 'user_id', 'name', 'phone', 'city', 'quantity', 'notes', 'status'];

    protected $casts = ['quantity' => 'float'];

    public const STATUSES = ['new' => 'جديد', 'quoted' => 'تم إرسال عرض', 'closed' => 'مغلق'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An external manufacturing order shared between two companies on the platform:
 * the requester (a contractor) asks a partner factory to produce items. The
 * partner sees it in their inbox, accepts/rejects, then moves it through
 * production until the requester confirms receipt.
 */
class ExternalWorkOrder extends Model
{
    use Concerns\Auditable;

    public const STATUSES = [
        'sent' => 'مرسل — بانتظار المصنع',
        'accepted' => 'مقبول — بانتظار بدء الإنتاج',
        'rejected' => 'مرفوض',
        'in_production' => 'قيد الإنتاج',
        'ready' => 'جاهز للتسليم',
        'delivered' => 'تم الاستلام',
        'cancelled' => 'ملغي',
    ];

    /** Partner-side moves; each status opens the next one only. */
    public const PARTNER_FLOW = ['accepted' => 'in_production', 'in_production' => 'ready'];

    protected $fillable = [
        'requester_facility_id', 'partner_facility_id', 'number', 'title', 'description',
        'items', 'agreed_total', 'status', 'product_id', 'client_id', 'client_name',
        'due_date', 'partner_note', 'created_by', 'responded_at', 'delivered_at',
    ];

    protected $casts = [
        'items' => 'array',
        'agreed_total' => 'decimal:2',
        'due_date' => 'date',
        'responded_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function requester()
    {
        return $this->belongsTo(Facility::class, 'requester_facility_id');
    }

    public function partner()
    {
        return $this->belongsTo(Facility::class, 'partner_facility_id');
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isRequester(int $facilityId): bool
    {
        return (int) $this->requester_facility_id === $facilityId;
    }

    public function isPartner(int $facilityId): bool
    {
        return (int) $this->partner_facility_id === $facilityId;
    }
    public function translations()
    {
        return $this->hasMany(ExternalWorkOrderTranslation::class);
    }
}

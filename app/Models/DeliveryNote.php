<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A delivery note: produced goods leaving the factory to the client. */
class DeliveryNote extends Model
{
    use Concerns\Auditable, Concerns\HasCustomFields;

    public const STATUSES = [
        'draft' => 'مسودة',
        'dispatched' => 'في الطريق',
        'delivered' => 'تم التسليم',
        'cancelled' => 'ملغى',
    ];

    protected $fillable = [
        'facility_id', 'number', 'work_order_id', 'client_id', 'client_name', 'client_phone', 'address',
        'driver_name', 'vehicle_no', 'created_by', 'status', 'received_by', 'delivered_at',
    ];

    protected $casts = ['delivered_at' => 'datetime'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function items()
    {
        return $this->hasMany(DeliveryNoteItem::class)->orderBy('sort')->orderBy('id');
    }

    public function events()
    {
        return $this->hasMany(DeliveryNoteEvent::class)->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}

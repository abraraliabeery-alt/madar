<?php

namespace App\Models\Integration;

use App\Models\Facility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A company's webhook receiver. The signing secret is stored encrypted. */
class WebhookEndpoint extends Model
{
    public const EVENTS = [
        'invoice.created' => ['إنشاء فاتورة', 'Invoice created'],
        'invoice.paid' => ['سداد فاتورة', 'Invoice paid'],
        'invoice.cancelled' => ['إلغاء فاتورة', 'Invoice cancelled'],
        'payment.created' => ['تسجيل دفعة', 'Payment created'],
        'payment_certificate.approved' => ['اعتماد مستخلص', 'Payment certificate approved'],
        'purchase_order.created' => ['إنشاء أمر شراء', 'Purchase order created'],
        'employee.created' => ['إضافة موظف', 'Employee created'],
    ];

    /** Disabled automatically after this many deliveries in a row fail for good. */
    public const MAX_CONSECUTIVE_FAILURES = 15;

    protected $fillable = ['facility_id', 'url', 'secret', 'events', 'active', 'consecutive_failures', 'disabled_at', 'disabled_reason', 'created_by'];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret' => 'encrypted',
        'events' => 'array',
        'active' => 'boolean',
        'disabled_at' => 'datetime',
        'consecutive_failures' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn (self $e) => \App\Support\Integration\Webhooks::forgetFacility((int) $e->facility_id));
        static::deleted(fn (self $e) => \App\Support\Integration\Webhooks::forgetFacility((int) $e->facility_id));
    }

    public static function newSecret(): string
    {
        return 'whsec_' . Str::random(40);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function listensTo(string $event): bool
    {
        return in_array($event, (array) $this->events, true) || in_array('*', (array) $this->events, true);
    }
}

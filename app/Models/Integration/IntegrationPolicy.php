<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;

/** Per-company integration policy, changed only by the platform admin. */
class IntegrationPolicy extends Model
{
    protected $fillable = ['facility_id', 'allow_private_webhooks', 'updated_by'];

    protected $casts = ['allow_private_webhooks' => 'boolean'];

    /** On-prem enterprise customers: webhooks may target private-network (RFC 1918) addresses. */
    public static function allowsPrivateWebhooks(?int $facilityId): bool
    {
        return $facilityId
            && (bool) self::where('facility_id', $facilityId)->value('allow_private_webhooks');
    }
}

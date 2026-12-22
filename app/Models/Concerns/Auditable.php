<?php

namespace App\Models\Concerns;

use App\Support\AuditTrail;

/**
 * Records every create / change / delete of the model in audit_logs:
 * who did it, when, from where, and the old and new value of each field.
 * The log is append-only: nothing in the app edits or deletes it.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($model) => AuditTrail::record($model, 'created'));
        static::updated(fn ($model) => AuditTrail::record($model, 'updated'));
        static::deleted(fn ($model) => AuditTrail::record($model, 'deleted'));
    }

    /** Fields not worth recording (timestamps, secrets, caches). Models may extend it. */
    public function auditExclude(): array
    {
        return ['created_at', 'updated_at', 'password', 'remember_token'];
    }
}

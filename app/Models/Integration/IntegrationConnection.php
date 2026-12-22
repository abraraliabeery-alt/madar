<?php

namespace App\Models\Integration;

use App\Integrations\Contracts\IntegrationProvider;
use App\Integrations\Support\IntegrationRegistry;
use App\Integrations\Support\Mask;
use App\Models\Facility;
use Illuminate\Database\Eloquent\Model;

/** A company's (or the platform's) configured connection to one provider. Credentials are encrypted at rest. */
class IntegrationConnection extends Model
{
    protected $fillable = [
        'facility_id', 'provider', 'credentials', 'settings', 'status', 'enabled',
        'last_checked_at', 'last_check_result', 'last_sync_at', 'last_sync_result', 'updated_by',
    ];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'settings' => 'array',
        'enabled' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_check_result' => 'array',
        'last_sync_at' => 'datetime',
        'last_sync_result' => 'array',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function logs()
    {
        return $this->hasMany(IntegrationLog::class);
    }

    public function providerInstance(): ?IntegrationProvider
    {
        return app(IntegrationRegistry::class)->get($this->provider);
    }

    /** Field name => display value, secrets masked to the last 4 characters. */
    public function maskedCredentials(): array
    {
        $provider = $this->providerInstance();
        $creds = (array) ($this->credentials ?? []);
        $out = [];
        foreach ($provider?->credentialSchema() ?? [] as $field) {
            $v = $creds[$field->name] ?? null;
            $out[$field->name] = $field->secret ? Mask::secret(is_scalar($v) ? (string) $v : null) : $v;
        }

        return $out;
    }
}

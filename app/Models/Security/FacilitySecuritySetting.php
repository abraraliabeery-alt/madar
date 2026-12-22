<?php

namespace App\Models\Security;

use App\Models\Facility;
use Illuminate\Database\Eloquent\Model;

class FacilitySecuritySetting extends Model
{
    public const PROVIDERS = [
        'entra' => 'Microsoft Entra ID (Azure AD)',
        'google' => 'Google Workspace',
        'oidc' => 'OpenID Connect',
    ];

    protected $fillable = ['facility_id', 'require_two_factor', 'sso_enabled', 'sso_provider', 'sso_client_id', 'sso_client_secret',
        'sso_tenant', 'sso_issuer', 'sso_domains', 'sso_satisfies_two_factor', 'updated_by'];

    protected $hidden = ['sso_client_secret'];

    protected $casts = [
        'require_two_factor' => 'boolean',
        'sso_enabled' => 'boolean',
        'sso_client_secret' => 'encrypted',
        'sso_domains' => 'array',
        'sso_satisfies_two_factor' => 'boolean',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public static function for(int $facilityId): self
    {
        return static::firstOrNew(['facility_id' => $facilityId], ['sso_satisfies_two_factor' => true]);
    }

    /** The OIDC issuer the ID token must come from (also where discovery is read). */
    public function issuer(): ?string
    {
        return match ($this->sso_provider) {
            'entra' => $this->sso_tenant ? 'https://login.microsoftonline.com/' . $this->sso_tenant . '/v2.0' : null,
            'google' => 'https://accounts.google.com',
            'oidc' => $this->sso_issuer ? rtrim($this->sso_issuer, '/') : null,
            default => null,
        };
    }

    public function ssoReady(): bool
    {
        return $this->sso_enabled && $this->issuer() && $this->sso_client_id && $this->sso_client_secret
            && !empty($this->sso_domains)
            // Entra: a pinned tenant id (common/organizations would let any tenant in)
            && ($this->sso_provider !== 'entra' || preg_match('/^[0-9a-f-]{36}$/i', (string) $this->sso_tenant))
            // Google: a Workspace domain, so personal gmail accounts cannot sign in
            && ($this->sso_provider !== 'google' || (string) $this->sso_tenant !== '');
    }

    public function ownsEmailDomain(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));

        return $domain !== '' && in_array($domain, array_map('strtolower', $this->sso_domains ?? []), true);
    }
}

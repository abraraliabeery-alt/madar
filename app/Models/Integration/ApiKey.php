<?php

namespace App\Models\Integration;

use App\Models\Facility;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A company's integration API key. Only a sha256 of the token is stored. */
class ApiKey extends Model
{
    /** Scope => [Arabic label, English label]. "resource:write" implies "resource:read". */
    public const SCOPES = [
        'invoices:read' => ['قراءة الفواتير', 'Read invoices'],
        'invoices:write' => ['إنشاء الفواتير', 'Create invoices'],
        'payments:read' => ['قراءة الدفعات', 'Read payments'],
        'payments:write' => ['تسجيل الدفعات', 'Create payments'],
        'customers:read' => ['قراءة العملاء والمستأجرين', 'Read customers/tenants'],
        'suppliers:read' => ['قراءة الموردين', 'Read suppliers'],
        'projects:read' => ['قراءة المشاريع', 'Read projects'],
        'certificates:read' => ['قراءة المستخلصات', 'Read payment certificates'],
        'journals:read' => ['قراءة القيود اليومية', 'Read journal entries'],
        'accounts:read' => ['قراءة دليل الحسابات', 'Read chart of accounts'],
        'employees:read' => ['قراءة الموظفين', 'Read employees'],
    ];

    public const TOKEN_PREFIX = 'mdr_';

    protected $fillable = [
        'facility_id', 'name', 'prefix', 'token_hash', 'scopes', 'rate_limit_per_minute',
        'last_used_at', 'last_used_ip', 'expires_at', 'revoked_at', 'revoked_by', 'created_by',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'scopes' => 'array',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'rate_limit_per_minute' => 'integer',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Create a key and return [model, plain token]. The plain token is shown once and never stored.
     * Format: mdr_<8-char public prefix>_<40-char secret>.
     */
    public static function issue(int $facilityId, string $name, array $scopes, ?int $createdBy = null, $expiresAt = null, int $ratePerMinute = 120): array
    {
        $public = strtolower(Str::random(8));
        $token = self::TOKEN_PREFIX . $public . '_' . Str::random(40);

        $key = self::create([
            'facility_id' => $facilityId,
            'name' => $name,
            'prefix' => self::TOKEN_PREFIX . $public,
            'token_hash' => hash('sha256', $token),
            'scopes' => array_values(array_intersect(array_keys(self::SCOPES), $scopes)),
            'rate_limit_per_minute' => $ratePerMinute,
            'expires_at' => $expiresAt,
            'created_by' => $createdBy,
        ]);

        return [$key, $token];
    }

    public static function findByToken(?string $token): ?self
    {
        if (!$token || !str_starts_with($token, self::TOKEN_PREFIX)) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $token))->first();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return !$this->isRevoked() && !$this->isExpired();
    }

    public function hasScope(string $scope): bool
    {
        $scopes = (array) $this->scopes;
        if (in_array($scope, $scopes, true)) {
            return true;
        }
        // write implies read on the same resource
        if (str_ends_with($scope, ':read')) {
            return in_array(substr($scope, 0, -5) . ':write', $scopes, true);
        }

        return false;
    }

    public function revoke(?int $by = null): void
    {
        if (!$this->revoked_at) {
            $this->forceFill(['revoked_at' => now(), 'revoked_by' => $by])->save();
        }
    }
}

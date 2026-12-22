<?php

namespace App\Support\Wathq;

use App\Integrations\Providers\Government\WathqProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\IntegrationRegistry;
use App\Models\Integration\IntegrationConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Commercial registration + national address lookup through Wathq, normalized for the forms.
 * Uses the company's own Wathq key when configured, otherwise the platform key. Results are cached
 * (each inquiry is billed) and the verification is remembered for the badge.
 */
final class WathqLookup
{
    public const CACHE_HOURS = 24;

    public static function context(int $facilityId): ?ConnectionContext
    {
        $p = app(IntegrationRegistry::class)->get('wathq');
        if (!$p instanceof WathqProvider || !\App\Support\SchemaGuard::has('integration_connections') || !\App\Support\SchemaGuard::has('wathq_verifications')) {
            return null;
        }
        $c = IntegrationConnection::where('facility_id', $facilityId)->where('provider', 'wathq')->where('enabled', true)->first();
        if ($c && filled(($c->credentials ?? [])['api_key'] ?? null)) {
            return ConnectionContext::forConnection($c, $p);
        }
        $platform = IntegrationConnection::whereNull('facility_id')->where('provider', 'wathq')->first();
        if ($platform && !$platform->enabled) {
            return null;   // switched off by the platform admin
        }
        $ctx = ConnectionContext::platform($p);
        $ctx->facilityId = $facilityId;   // logs belong to the company that asked

        return filled($ctx->get('api_key')) ? $ctx : null;
    }

    public static function available(int $facilityId): bool
    {
        return self::context($facilityId) !== null;
    }

    /** @return array{ok: bool, message?: string, data?: array} */
    public static function lookup(int $facilityId, string $cr, ?int $userId = null): array
    {
        $cr = strtr(trim($cr), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        if (!preg_match('/^\d{10}$/', $cr)) {
            return ['ok' => false, 'message' => __('السجل التجاري أو الرقم الموحد 10 أرقام.')];
        }
        $ctx = self::context($facilityId);
        if (!$ctx) {
            return ['ok' => false, 'message' => __('خدمة واثق غير مفعلة. أضف مفتاح واثق من صفحة التكاملات.')];
        }
        $key = 'wathq:' . $facilityId . ':' . $cr;
        $data = Cache::get($key);
        if (!$data) {
            /** @var WathqProvider $p */
            $p = $ctx->provider;
            $auth = fn ($req) => $req->withHeaders(['apiKey' => (string) $ctx->get('api_key')]);
            $r = $ctx->http()->send('GET', $p->url($ctx, 'cr', $cr), [], 'cr lookup', $auth);
            if (!$r || $r->status() === 404 || $r->status() === 400) {
                return ['ok' => false, 'message' => $r ? __('لا يوجد سجل تجاري بهذا الرقم.') : __('تعذر الوصول إلى واثق؛ حاول لاحقا.')];
            }
            if (!$r->successful()) {
                return ['ok' => false, 'message' => in_array($r->status(), [401, 403], true) ? __('رفض واثق مفتاح API أو الاشتراك لا يشمل هذه الخدمة.') : __('واثق أجاب بخطأ :c', ['c' => $r->status()])];
            }
            $data = self::normalize((array) $r->json());
            $a = $ctx->http()->send('GET', $p->url($ctx, 'address', $cr), [], 'address lookup', $auth);
            if ($a && $a->successful()) {
                $data['address'] = self::address((array) $a->json());
            }
            $data['cr_number'] = $data['cr_number'] ?: $cr;
            Cache::put($key, $data, now()->addHours(self::CACHE_HOURS));
        }
        DB::table('wathq_verifications')->updateOrInsert(['facility_id' => $facilityId, 'cr_number' => $cr], [
            'name' => mb_substr((string) $data['name'], 0, 250) ?: null, 'status' => mb_substr((string) $data['status'], 0, 50) ?: null,
            'expiry_date' => $data['expiry_date'], 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'verified_by' => $userId, 'verified_at' => now(),
        ]);

        return ['ok' => true, 'data' => $data];
    }

    /** Wathq field names changed between versions: read the common spellings. */
    public static function normalize(array $j): array
    {
        $pick = function (array $keys) use ($j) {
            foreach ($keys as $k) {
                $v = data_get($j, $k);
                if (is_scalar($v) && $v !== '') {
                    return (string) $v;
                }
            }

            return null;
        };
        $expiry = $pick(['expiryDate', 'expiryDateGregorian', 'crExpiryDate', 'status.expiryDate', 'expiry_date']);

        return [
            'name' => $pick(['crName', 'name', 'crEntityName', 'tradeName']),
            'cr_number' => $pick(['crNumber', 'crNationalNumber', 'cr', 'crMainNumber']),
            'unified_number' => $pick(['crNationalNumber', 'unifiedNumber', 'crEntityNumber']),
            'status' => $pick(['status.name', 'status.nameEn', 'status', 'crStatus']),
            'issue_date' => self::isoDate($pick(['issueDate', 'issueDateGregorian', 'issue_date'])),
            'expiry_date' => self::isoDate($expiry),
            'entity_type' => $pick(['businessType.name', 'entityType.name', 'companyForm.name', 'businessType']),
            'city' => $pick(['location.name', 'address.general.city', 'headquarterCityName', 'city']),
            'capital' => $pick(['capital.paidAmount', 'capital.announcedAmount', 'capital']),
            'activities' => collect((array) (data_get($j, 'activities.isic') ?? data_get($j, 'activities') ?? []))->map(fn ($a) => is_array($a) ? ($a['name'] ?? $a['nameEn'] ?? null) : $a)->filter(fn ($a) => is_string($a))->take(5)->values()->all(),
            'address' => null,
        ];
    }

    public static function address(array $j): ?array
    {
        $a = isset($j[0]) && is_array($j[0]) ? $j[0] : ($j['address'] ?? $j['nationalAddress'] ?? $j);
        if (!is_array($a)) {
            return null;
        }
        $get = fn (array $keys) => collect($keys)->map(fn ($k) => data_get($a, $k))->first(fn ($v) => is_scalar($v) && $v !== '');
        $out = array_filter([
            'building' => $get(['buildingNumber', 'building_number']), 'street' => $get(['streetName', 'street']),
            'district' => $get(['district', 'districtName']), 'city' => $get(['city', 'cityName']),
            'postal_code' => $get(['zipCode', 'postalCode', 'postCode']), 'additional' => $get(['additionalNumber', 'additionalNo']),
            'short' => $get(['shortAddress']),
        ], fn ($v) => $v !== null);
        if (!$out) {
            return null;
        }
        $out['line'] = trim(implode('، ', array_filter([trim(($out['building'] ?? '') . ' ' . ($out['street'] ?? '')), $out['district'] ?? null, $out['city'] ?? null, isset($out['postal_code']) ? $out['postal_code'] . (isset($out['additional']) ? '-' . $out['additional'] : '') : null])));

        return $out;
    }

    private static function isoDate(?string $v): ?string
    {
        if (!$v) {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return $m[0];
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }

        return null;
    }

    /** Badge data for one company: cr => verification (one query per request). */
    public static function verified(int $facilityId): array
    {
        static $memo = [];

        if (!\App\Support\SchemaGuard::has('wathq_verifications')) {
            return [];
        }

        return $memo[$facilityId] ??= DB::table('wathq_verifications')->where('facility_id', $facilityId)->get(['cr_number', 'name', 'status', 'expiry_date', 'verified_at'])->keyBy('cr_number')->all();
    }
}

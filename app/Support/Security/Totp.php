<?php

namespace App\Support\Security;

use ParagonIE\ConstantTime\Base32;

/** RFC 6238 time-based one-time passwords (Google Authenticator, Microsoft Authenticator, Authy…). */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    public static function newSecret(): string
    {
        return rtrim(Base32::encodeUpper(random_bytes(20)), '=');   // 160 bits, as RFC 4226 recommends
    }

    public static function at(string $secret, int $step, int $digits = self::DIGITS, string $algo = 'sha1', bool $rawSecret = false): string
    {
        $key = $rawSecret ? $secret : Base32::decodeUpper(self::pad(strtoupper($secret)));
        $hash = hash_hmac($algo, pack('J', $step), $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * The matching time step (current one ±$window for clock drift), or null. Steps at or before
     * $lastUsedStep are refused so an observed code cannot be replayed.
     */
    public static function verify(string $secret, string $code, ?int $lastUsedStep = null, int $window = 1, ?int $time = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $now = self::step($time);
        for ($s = $now - $window; $s <= $now + $window; $s++) {
            if ($lastUsedStep !== null && $s <= $lastUsedStep) {
                continue;
            }
            if (hash_equals(self::at($secret, $s), $code)) {
                return $s;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?' . http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private static function pad(string $b32): string
    {
        return str_pad($b32, (int) (ceil(strlen($b32) / 8) * 8), '=');
    }
}

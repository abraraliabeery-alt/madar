<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/** One phone format everywhere (E.164, e.g. +966551234567), so login and team accounts match. */
class Phone
{
    public static function normalize(string $input, string $defaultRegion = 'SA'): string
    {
        $s = preg_replace('/[^0-9+]/', '', trim($input)) ?? '';
        if ($s === '') {
            return '';
        }

        if (class_exists('\libphonenumber\PhoneNumberUtil')) {
            try {
                $util = \libphonenumber\PhoneNumberUtil::getInstance();
                $proto = $util->parse($s, strtoupper($defaultRegion));

                return $util->isValidNumber($proto) ? $util->format($proto, \libphonenumber\PhoneNumberFormat::E164) : '';
            } catch (\Throwable $e) {
                Log::warning('Phone normalization failed, falling back', ['input' => $input, 'error' => $e->getMessage()]);
            }
        }

        $digits = preg_replace('/\D/', '', $s) ?? '';
        if ($defaultRegion === 'SA') {
            if ((str_starts_with($digits, '9665') || str_starts_with($digits, '966')) && strlen($digits) === 12) {
                return '+' . $digits;
            }
            if (str_starts_with($digits, '05') && strlen($digits) === 10) {
                return '+966' . substr($digits, 1);
            }
            if (str_starts_with($digits, '5') && strlen($digits) === 9) {
                return '+966' . $digits;
            }
        }

        return '';
    }

    /** The value that identifies a number whatever its spelling; null when it isn't a valid number. */
    public static function key(?string $input): ?string
    {
        return self::normalize((string) $input) ?: null;
    }

    /** Is this number already used by another account (in any of its stored spellings)? */
    public static function takenBy(string $input, ?int $exceptUserId = null): bool
    {
        $normalized = self::normalize($input);
        $variants = array_values(array_unique(array_filter([trim($input), $normalized, $normalized ? '0' . substr($normalized, 4) : null])));

        return \App\Models\User::whereIn('phone_number', $variants)
            ->when($exceptUserId, fn ($q) => $q->where('id', '!=', $exceptUserId))
            ->exists();
    }
}

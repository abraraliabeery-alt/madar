<?php

namespace App\Support\Security;

use App\Models\Security\FacilitySecuritySetting;
use App\Models\Security\TwoFactorCredential;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Enrolment, verification and the per-session "second factor passed" flag. */
final class TwoFactor
{
    public const SESSION_KEY = 'two_factor_passed_for';

    public const RECOVERY_CODES = 8;

    public static function credential(User $user): ?TwoFactorCredential
    {
        return TwoFactorCredential::where('user_id', $user->id)->first();
    }

    public static function enabled(User $user): bool
    {
        return (bool) self::credential($user)?->isConfirmed();
    }

    /** Any of the user's companies asks every member to use two-factor. */
    public static function requiredFor(User $user): bool
    {
        $ids = $user->facilities()->pluck('facilities.id');

        return $ids->isNotEmpty() && FacilitySecuritySetting::whereIn('facility_id', $ids)->where('require_two_factor', true)->exists();
    }

    /** Starts (or restarts, while unconfirmed) enrolment and returns the pending credential. */
    public static function begin(User $user): TwoFactorCredential
    {
        $cred = self::credential($user);
        if ($cred && $cred->isConfirmed()) {
            return $cred;
        }

        return TwoFactorCredential::updateOrCreate(['user_id' => $user->id], ['secret' => Totp::newSecret(), 'confirmed_at' => null, 'last_used_step' => null, 'recovery_codes' => null]);
    }

    /** Confirms enrolment with a first code; returns the plain recovery codes (shown once). */
    public static function confirm(User $user, string $code): ?array
    {
        $cred = self::credential($user);
        if (!$cred || $cred->isConfirmed()) {
            return null;
        }
        $step = Totp::verify($cred->secret, $code);
        if ($step === null) {
            return null;
        }
        $codes = self::freshRecoveryCodes($cred);
        $cred->forceFill(['confirmed_at' => now(), 'last_used_step' => $step])->save();
        $user->forceFill(['two_factor_enabled' => true])->saveQuietly();

        return $codes;
    }

    public static function regenerateRecoveryCodes(User $user): array
    {
        $cred = self::credential($user);
        abort_unless($cred && $cred->isConfirmed(), 404);

        return self::freshRecoveryCodes($cred);
    }

    public static function disable(User $user): void
    {
        TwoFactorCredential::where('user_id', $user->id)->delete();
        $user->forceFill(['two_factor_enabled' => false])->saveQuietly();
    }

    /** A 6-digit code from the app, or one of the recovery codes (each works once). */
    public static function check(User $user, string $input): bool
    {
        return DB::transaction(function () use ($user, $input) {
            $cred = TwoFactorCredential::where('user_id', $user->id)->lockForUpdate()->first();
            if (!$cred || !$cred->isConfirmed()) {
                return false;
            }
            $input = trim($input);
            if (preg_match('/^\d{3}\s?\d{3}$/', $input)) {
                $step = Totp::verify($cred->secret, $input, $cred->last_used_step);
                if ($step !== null) {
                    $cred->forceFill(['last_used_step' => $step])->save();

                    return true;
                }

                return false;
            }
            $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input));
            $codes = $cred->recovery_codes ?? [];
            foreach ($codes as $i => $hash) {
                if ($normalized !== '' && Hash::check($normalized, $hash)) {
                    unset($codes[$i]);
                    $cred->forceFill(['recovery_codes' => array_values($codes)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    public static function remainingRecoveryCodes(User $user): int
    {
        return count(self::credential($user)?->recovery_codes ?? []);
    }

    public static function markPassed(User $user): void
    {
        session([self::SESSION_KEY => $user->id]);
    }

    public static function passed(User $user): bool
    {
        return (int) session(self::SESSION_KEY) === (int) $user->id;
    }

    public static function qrSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd())))->writeString($uri);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    private static function freshRecoveryCodes(TwoFactorCredential $cred): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $plain[] = strtoupper(Str::random(5) . '-' . Str::random(5));
        }
        $cred->forceFill(['recovery_codes' => array_map(fn ($c) => Hash::make(str_replace('-', '', $c)), $plain)])->save();

        return $plain;
    }
}

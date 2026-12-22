<?php

namespace App\Integrations\Support;

/** Removes secrets from anything written to integration_logs. */
final class Redactor
{
    private const SENSITIVE = '/(pass(word)?|secret|token|api[_-]?key|apikey|authorization|app[_-]?sid|signature|private|credential|otp|^key$)/i';

    /** @param string[] $knownSecrets actual secret values to scrub wherever they appear */
    public static function value(mixed $value, array $knownSecrets = []): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = is_string($k) && preg_match(self::SENSITIVE, $k) ? '[REDACTED]' : self::value($v, $knownSecrets);
            }

            return $out;
        }
        if (is_string($value)) {
            return self::string($value, $knownSecrets);
        }

        return $value;
    }

    public static function string(string $text, array $knownSecrets = []): string
    {
        foreach ($knownSecrets as $secret) {
            if (is_string($secret) && mb_strlen($secret) >= 4) {
                $text = str_replace([$secret, rawurlencode($secret), base64_encode($secret)], '[REDACTED]', $text);
            }
        }
        // JSON bodies: "access_token": "…", "client_secret": "…"
        $text = preg_replace('/("[A-Za-z_]*(?:token|secret|password|api_?key)[A-Za-z_]*"\s*:\s*)"[^"]*"/i', '$1"[REDACTED]"', $text);
        // query-string and header style "key=value" / "Bearer xyz"
        $text = preg_replace('/((?:token|key|secret|password|appsid|app_sid|api_key|signature)=)[^&\s"]+/i', '$1[REDACTED]', $text);
        $text = preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/', '$1 [REDACTED]', $text);

        return $text;
    }

    public static function summary(mixed $value, array $knownSecrets = [], int $max = 2000): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        $clean = self::value($value, $knownSecrets);
        $text = is_string($clean) ? $clean : json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return mb_substr((string) $text, 0, $max);
    }
}

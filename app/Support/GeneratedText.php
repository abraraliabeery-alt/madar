<?php

namespace App\Support;

/**
 * Shows text the platform generated and stored in Arabic (journal descriptions and the like) in the reader's language,
 * through the same translation files as the rest of the interface. The stored text is never changed.
 *
 * A stored text is usually a label plus data, e.g. «تحصيل من مشتري - RS-2026-00004» or «إثبات إيراد بنسبة الإنجاز 55%».
 * Each part between separators is translated when the whole part, or its longest leading words, is a translation key;
 * numbers, codes and names stay as they were.
 */
class GeneratedText
{
    private const SEPARATORS = '/(\s+[—–-]\s+|:\s+|\s*\|\s*|،\s+|\(|\))/u';

    public static function show(?string $text, ?string $locale = null): string
    {
        $text = (string) $text;
        $locale ??= app()->getLocale();
        if ($text === '' || $locale === 'ar' || !preg_match('/\p{Arabic}/u', $text)) {
            return $text;
        }
        if (($whole = self::key($text, $locale)) !== null) {
            return $whole;
        }

        $parts = preg_split(self::SEPARATORS, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(fn ($p) => preg_match(self::SEPARATORS, $p) ? $p : self::part($p, $locale), $parts));
    }

    private static function part(string $part, string $locale): string
    {
        $trimmed = trim($part);
        if ($trimmed === '' || !preg_match('/\p{Arabic}/u', $trimmed)) {
            return $part;
        }
        if (($t = self::key($trimmed, $locale)) !== null) {
            return str_replace($trimmed, $t, $part);
        }
        // Longest run of leading words that is a known label; what follows (a number, a name) stays
        $words = preg_split('/\s+/u', $trimmed);
        for ($n = count($words) - 1; $n >= 1; $n--) {
            $head = implode(' ', array_slice($words, 0, $n));
            $rest = implode(' ', array_slice($words, $n));
            // A one-word label before more Arabic words is too loose (it would leave half a phrase untranslated)
            if (($n >= 2 || !preg_match('/\p{Arabic}/u', $rest)) && ($t = self::key($head, $locale)) !== null) {
                return str_replace($trimmed, $t . ' ' . implode(' ', array_slice($words, $n)), $part);
            }
        }

        return $part;
    }

    private static function key(string $key, string $locale): ?string
    {
        $t = __($key, [], $locale);

        return is_string($t) && $t !== $key ? $t : null;
    }
}

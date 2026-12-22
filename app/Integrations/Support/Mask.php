<?php

namespace App\Integrations\Support;

final class Mask
{
    /** "••••••••abcd": only the last 4 characters are ever shown. */
    public static function secret(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $tail = mb_strlen($value) > 8 ? mb_substr($value, -4) : '';

        return str_repeat('•', 8) . $tail;
    }
}

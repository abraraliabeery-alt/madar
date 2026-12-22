<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Saudi VAT registration number (TIN): 15 digits, starting and ending with 3.
 */
class SaudiVatNumber implements ValidationRule
{
    public static function isValid(?string $value): bool
    {
        return is_string($value) && (bool) preg_match('/^3\d{13}3$/', $value);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!self::isValid(is_scalar($value) ? (string) $value : null)) {
            $fail(__('الرقم الضريبي يجب أن يتكون من 15 رقما ويبدأ وينتهي بالرقم 3.'));
        }
    }
}

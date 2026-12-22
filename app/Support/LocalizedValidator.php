<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Validator that never shows a raw field key (e.g. "client id", "items.0.qty") in an error message.
 * When a field has no display name of its own it falls back to the name of its last segment
 * ("items.*.qty" → "qty"), then to the same name without "_id" ("supplier_id" → "supplier").
 */
class LocalizedValidator extends Validator
{
    public function getDisplayableAttribute($attribute)
    {
        $name = parent::getDisplayableAttribute($attribute);

        if (! $this->looksRaw($attribute, $name)) {
            return $name;
        }

        $segments = array_values(array_filter(explode('.', $attribute), fn ($s) => $s !== '*' && ! ctype_digit($s)));
        $leaf = end($segments) ?: $attribute;

        foreach ([$leaf, preg_replace('/_id$/', '', $leaf)] as $key) {
            $line = "validation.attributes.{$key}";
            $translated = $this->translator->get($line);
            if (is_string($translated) && $translated !== $line) {
                return $translated;
            }
        }

        return $name;
    }

    /** The parent fell back to the humanised key: no translation was found. */
    private function looksRaw(string $attribute, string $name): bool
    {
        return $name === str_replace('_', ' ', Str::snake($attribute))
            || $name === $attribute
            || preg_match('/^[a-z0-9_ .*]+$/', $name) === 1;
    }
}

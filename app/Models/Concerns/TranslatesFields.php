<?php

namespace App\Models\Concerns;

/**
 * Read a translated column from the model's `translations` relation:
 * the current locale first, then any saved language.
 */
trait TranslatesFields
{
    public function tr(string $field, $locale = null): ?string
    {
        $locale = $locale ?: app()->getLocale();
        $rows = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();
        $row = $rows->firstWhere('locale', $locale) ?? $rows->first();

        return $row?->{$field};
    }

    /** Save [['locale' => .., field => ..], ...] into the translations table (rows without the required field are removed). */
    public function syncTranslations(array $items, array $fields, string $requiredField): void
    {
        foreach ($items as $item) {
            $locale = $item['locale'] ?? null;
            if (!$locale) {
                continue;
            }
            if (blank($item[$requiredField] ?? null)) {
                $this->translations()->where('locale', $locale)->delete();
                continue;
            }
            $this->translations()->updateOrCreate(
                ['locale' => $locale],
                collect($fields)->mapWithKeys(fn ($f) => [$f => $item[$f] ?? null])->all()
            );
        }
        $this->unsetRelation('translations');
    }
}

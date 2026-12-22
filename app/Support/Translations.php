<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sync for the translations-repeater component: each row posts
 * translations[i][locale] + one or more text fields (name/title/description).
 * Every translated row is updateOrCreate'd per locale; locales missing from the
 * submission are removed — but only when the key was actually submitted, so
 * plain name posts (API / older clients) never wipe existing rows.
 */
class Translations
{
    /** Validation rules for the repeater. $fields[0] is the required display name. */
    public static function rules(array $fields = ['name'], bool $primaryRequired = true): array
    {
        $locales = implode(',', array_keys(config('locales.available', ['ar' => []])) ?: ['ar']);
        $rules = [
            // When rows are posted, at least one must carry the main text, and a chosen language needs it too
            'translations' => ['nullable', 'array', function ($attribute, $value, $fail) use ($fields, $primaryRequired) {
                if (!$primaryRequired || !is_array($value) || $value === []) {
                    return;
                }
                $primary = $fields[0];
                $any = false;
                foreach (array_values($value) as $i => $row) {
                    $has = trim((string) ($row[$primary] ?? '')) !== '';
                    $any = $any || $has;
                    if ($i > 0 && !$has && trim((string) ($row['locale'] ?? '')) !== '') {
                        return $fail(__('أدخل النص للغة المختارة أو احذف الترجمة الفارغة'));
                    }
                }
                if (!$any) {
                    $fail(__('أدخل الاسم في ترجمة واحدة على الأقل'));
                }
            }],
            'translations.*.locale' => 'nullable|string|distinct|in:' . $locales,
        ];
        foreach ($fields as $i => $field) {
            $rules["translations.*.{$field}"] = $i === 0 ? 'nullable|string|max:255' : 'nullable|string|max:5000';
        }

        return $rules;
    }

    /**
     * Persist the submitted rows. Deletes locales not submitted. An empty array
     * means "not submitted" (no change); rows without the primary field abort.
     * @param array<int, array<string, mixed>>|null $rows
     */
    public static function sync(Model $model, ?array $rows, array $fields = ['name'], array $defaults = [], bool $primaryRequired = true): void
    {
        if (!is_array($rows) || $rows === []) {
            return;
        }

        $kept = [];
        foreach ($rows as $row) {
            $locale = trim((string) ($row['locale'] ?? ''));
            $values = [];
            foreach ($fields as $f) {
                $v = trim((string) ($row[$f] ?? ''));
                $values[$f] = $v === '' ? null : $v;
            }
            if ($locale === '') {
                continue;
            }
            if ($primaryRequired ? $values[$fields[0]] !== null : array_filter($values, fn ($v) => $v !== null)) {
                $row = $model->translations()->firstOrNew(['locale' => $locale]);
                if (!$row->exists) {
                    $row->fill($defaults);
                }
                $row->fill($values)->save();
            }
            $kept[] = $locale;
        }
        if ($kept === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'translations' => __('أدخل الاسم في ترجمة واحدة على الأقل'),
            ]);
        }

        $model->translations()->whereNotIn('locale', $kept)->delete();
    }

    /**
     * Rows for the repeater: the saved translations, else one row of the model's own columns
     * (records created before translations existed), else nothing.
     */
    public static function items(?Model $model, array $fields): array
    {
        if (!$model || !$model->exists) {
            return [];
        }
        $rows = $model->translations->map(fn ($t) => ['locale' => $t->locale] + collect($fields)->mapWithKeys(fn ($f) => [$f => $t->{$f}])->all())->values()->all();
        if ($rows) {
            return $rows;
        }
        $own = collect($fields)->mapWithKeys(fn ($f) => [$f => $model->getAttribute($f)])->filter(fn ($v) => filled($v))->all();

        return $own ? [['locale' => app()->getLocale()] + $own] : [];
    }

    /**
     * Add/update some columns per locale without touching other locales or columns
     * (used where the row already holds a title and this form only adds follow-up text).
     * $defaults fills required columns when a locale row is created here.
     */
    public static function merge(Model $model, ?array $rows, array $fields, array $defaults = []): void
    {
        foreach ((array) $rows as $row) {
            $locale = trim((string) ($row['locale'] ?? ''));
            $values = [];
            foreach ($fields as $f) {
                $v = trim((string) ($row[$f] ?? ''));
                if ($v !== '') {
                    $values[$f] = $v;
                }
            }
            if ($locale === '' || !$values) {
                continue;
            }
            $existing = $model->translations()->where('locale', $locale)->first();
            $existing ? $existing->update($values) : $model->translations()->create($values + $defaults + ['locale' => $locale]);
        }
    }

    /**
     * Repeater rows when posted; otherwise keep the legacy single inputs
     * saving into the current locale so older clients keep working. Legacy
     * inputs carry the same names as the translation columns.
     */
    public static function syncFromRequest(Model $model, Request $request, array $fields = ['name'], string $legacyInput = 'name'): void
    {
        if ($request->has('translations')) {
            self::sync($model, $request->input('translations'), $fields);
            return;
        }
        $values = [];
        foreach ($fields as $f) {
            $v = trim((string) $request->input($f, ''));
            $values[$f] = $v === '' ? null : $v;
        }
        $primary = $legacyInput === $fields[0] ? $values[$fields[0]] : trim((string) $request->input($legacyInput, ''));
        if ($primary !== '' && $primary !== null) {
            $values[$fields[0]] = $values[$fields[0]] ?? $primary;
            $model->translations()->updateOrCreate(['locale' => app()->getLocale()], $values);
        }
    }
}

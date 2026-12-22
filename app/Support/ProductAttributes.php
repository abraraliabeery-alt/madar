<?php

namespace App\Support;

use App\Models\Attribute;
use App\Models\AttributeOption;
use App\Models\AttributeValue;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Field values of products (projects, nodes of the project tree, units, listings) in the typed attribute_values table
 * (entity_type = 'product'), the same store every other record type uses.
 *
 * Forms post a value as text; it is kept in the column of the field's type so filters and totals work:
 * number => value_number, date => value_date, boolean => value_bool, select => option_id (matched by the option's
 * label or id). A value that does not fit its type is kept as text rather than lost.
 */
class ProductAttributes
{
    public const ENTITY = 'product';

    /** Typed columns for one posted value. $options: the field's options (label / id). */
    public static function typedColumns(string $type, string $raw, $options = null): array
    {
        $cols = ['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_bool' => null, 'option_id' => null];
        $raw = trim($raw);
        switch ($type) {
            case 'number':
                $n = str_replace([',', '٬', ' '], '', strtr($raw, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']));
                is_numeric($n) && abs((float) $n) < 1e15 ? $cols['value_number'] = $n : $cols['value_text'] = $raw;
                break;
            case 'date':
                $d = self::date($raw);
                $d ? $cols['value_date'] = $d : $cols['value_text'] = $raw;
                break;
            case 'boolean':
                $b = match (mb_strtolower($raw)) {
                    '1', 'true', 'yes', 'on', 'نعم' => true,
                    '0', 'false', 'no', 'off', 'لا' => false,
                    default => null,
                };
                $b === null ? $cols['value_text'] = $raw : $cols['value_bool'] = $b;
                break;
            case 'select':
                // Forms post the option id; imports and older posts send its label in any language
                $options = collect($options ?? []);
                $match = (ctype_digit($raw) ? $options->first(fn ($o) => (int) $o->id === (int) $raw) : null)
                    ?? $options->first(fn ($o) => in_array($raw, $o instanceof AttributeOption ? $o->allLabels() : [(string) $o->label], true));
                $match ? $cols['option_id'] = $match->id : $cols['value_text'] = $raw;
                break;
            default:
                $cols['value_text'] = $raw;
        }

        return $cols;
    }

    /** The stored value as the text a form shows and posts back (the option's label for lists). */
    public static function displayRow($row): string
    {
        if (!empty($row->option_id)) {
            return (string) (AttributeOption::with('translations')->find($row->option_id)?->label ?? '');
        }
        if ($row->value_number !== null) {
            return self::number($row->value_number);
        }
        if ($row->value_date !== null) {
            return $row->value_date instanceof \DateTimeInterface ? $row->value_date->format('Y-m-d') : substr((string) $row->value_date, 0, 10);
        }
        if ($row->value_bool !== null) {
            return $row->value_bool ? '1' : '0';
        }

        return (string) ($row->value_text ?? '');
    }

    public static function number($v): string
    {
        $s = (string) $v;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function date(string $v): ?string
    {
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $d = \Carbon\Carbon::createFromFormat('!' . $format, $v);
                if ($d && $d->format($format) === $v) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /**
     * Save values: attribute id => posted text (null / '' removes the value). Only fields this product may use
     * (platform-wide or its own facility's, product fields) are written; others are ignored.
     */
    public static function set(Product $product, array $values): void
    {
        $ids = array_map('intval', array_keys($values));
        if (!$ids) {
            return;
        }
        $attributes = Attribute::whereIn('id', $ids)->where('entity_type', self::ENTITY)
            ->where(fn ($q) => $q->whereNull('facility_id')->when($product->facility_id, fn ($w) => $w->orWhere('facility_id', $product->facility_id)))
            ->with('options')->get()->keyBy('id');

        DB::transaction(function () use ($product, $values, $attributes) {
            foreach ($values as $id => $raw) {
                $attribute = $attributes[(int) $id] ?? null;
                if (!$attribute) {
                    continue;
                }
                $where = ['attribute_id' => $attribute->id, 'entity_type' => self::ENTITY, 'entity_id' => $product->id];
                $raw = is_array($raw) ? implode(',', $raw) : (string) ($raw ?? '');
                if (trim($raw) === '') {
                    AttributeValue::where($where)->delete();
                    continue;
                }
                AttributeValue::updateOrCreate($where, ['facility_id' => $product->facility_id] + self::typedColumns($attribute->type, $raw, $attribute->options));
            }
        });
        $product->unsetRelation('attributes');
    }

    /** Form rows [{attribute_id, value}, ...] (or [id => {attribute_id, value}]) as posted by the product / project forms. */
    public static function setFromRows(Product $product, ?array $rows, bool $replace = false): void
    {
        $values = [];
        foreach ((array) $rows as $key => $row) {
            $id = is_array($row) ? ($row['attribute_id'] ?? $key) : $key;
            if (!is_numeric($id)) {
                continue;
            }
            $values[(int) $id] = is_array($row) ? ($row['value'] ?? null) : $row;
        }
        if ($replace) {
            AttributeValue::where('entity_type', self::ENTITY)->where('entity_id', $product->id)
                ->whereNotIn('attribute_id', array_keys($values) ?: [0])->delete();
        }
        self::set($product, $values);
    }

    /** attribute id => display text, for pre-filling forms. */
    public static function values(Product $product): array
    {
        return self::valuesForMany([$product->id])[$product->id] ?? [];
    }

    /** attribute id => the value a form field holds (the option id for lists), for pre-filling forms. */
    public static function formValues(Product $product): array
    {
        return self::valuesForMany([$product->id], true)[$product->id] ?? [];
    }

    /** [product id => [attribute id => display text]] in one query; $forForm gives list fields their option id instead. */
    public static function valuesForMany(iterable $productIds, bool $forForm = false): array
    {
        $ids = collect($productIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $rows = DB::table('attribute_values')->where('entity_type', self::ENTITY)->whereIn('entity_id', $ids)->get();
        $labels = AttributeOption::with('translations')->whereIn('id', $rows->pluck('option_id')->filter()->unique())->get()
            ->mapWithKeys(fn ($o) => [$o->id => $o->label]);
        $out = [];
        foreach ($rows as $row) {
            $out[$row->entity_id][$row->attribute_id] = $row->option_id
                ? ($forForm ? (string) $row->option_id : (string) ($labels[$row->option_id] ?? ''))
                : self::displayRow($row);
        }

        return $out;
    }

    /** Sum of one numeric field over many products: [product id => number]. */
    public static function numbers(int $attributeId, iterable $productIds): Collection
    {
        $ids = collect($productIds)->filter()->unique()->values();

        return $ids->isEmpty() ? collect() : DB::table('attribute_values')->where('entity_type', self::ENTITY)
            ->where('attribute_id', $attributeId)->whereIn('entity_id', $ids)->whereNotNull('value_number')
            ->pluck('value_number', 'entity_id')->map(fn ($v) => (float) $v);
    }

    /** Copy every value of one product onto another (template copy); values already on the target are replaced. */
    public static function copy(Product $from, Product $to): int
    {
        $n = 0;
        foreach (AttributeValue::where('entity_type', self::ENTITY)->where('entity_id', $from->id)->get() as $v) {
            AttributeValue::updateOrCreate(
                ['attribute_id' => $v->attribute_id, 'entity_type' => self::ENTITY, 'entity_id' => $to->id],
                ['facility_id' => $to->facility_id] + $v->only(['value_text', 'value_number', 'value_date', 'value_bool', 'option_id'])
            );
            $n++;
        }

        return $n;
    }

    /**
     * SQL text of a product value, for comparing in queries over every type at once:
     * the option label, the number, the date, 1/0 or the text.
     */
    public static function valueSql(string $alias = 'attribute_values'): string
    {
        return "COALESCE((SELECT ao.label FROM attribute_options ao WHERE ao.id = {$alias}.option_id), "
            . "TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST({$alias}.value_number AS CHAR))), "
            . "CAST({$alias}.value_date AS CHAR), CAST({$alias}.value_bool AS CHAR), {$alias}.value_text)";
    }

    /** Numeric SQL of a product value (numbers, or text that reads as a number). */
    public static function numberSql(string $alias = 'attribute_values'): string
    {
        return "COALESCE({$alias}.value_number, CASE WHEN {$alias}.value_text REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$' THEN CAST({$alias}.value_text AS DECIMAL(20,4)) END)";
    }

    /**
     * Keep products whose field (id or key) satisfies a condition. $op: '=', 'like', '>=', '<=' (the last two numeric).
     */
    public static function whereValue($query, int|string $attribute, string $op, $value, string $productColumn = 'products.id')
    {
        return $query->whereExists(function ($q) use ($attribute, $op, $value, $productColumn) {
            $q->from('attribute_values')->selectRaw('1')
                ->whereColumn('attribute_values.entity_id', $productColumn)
                ->where('attribute_values.entity_type', self::ENTITY);
            if (is_int($attribute)) {
                $q->where('attribute_values.attribute_id', $attribute);
            } else {
                $q->join('attributes as av_attr', 'av_attr.id', '=', 'attribute_values.attribute_id')->where('av_attr.key', $attribute);
            }
            if (in_array($op, ['>=', '<=', '>', '<'], true)) {
                $q->whereRaw(self::numberSql() . " {$op} ?", [(float) $value]);
            } elseif ($op === 'like') {
                $q->whereRaw(self::valueSql() . ' LIKE ?', ['%' . addcslashes((string) $value, '%_\\') . '%']);
            } else {
                $q->whereRaw(self::valueSql() . ' = ?', [(string) $value]);
            }
        });
    }
}

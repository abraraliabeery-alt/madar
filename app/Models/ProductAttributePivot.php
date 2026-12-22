<?php

namespace App\Models;

use App\Support\ProductAttributes;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A product's field value, in the typed attribute_values table. `$attribute->pivot->value` reads it as text and
 * `attach($id, ['value' => ...])` / `updateExistingPivot($id, ['value' => ...])` write it into the column of its type,
 * so code written for the old text pivot keeps working.
 */
class ProductAttributePivot extends Pivot
{
    protected $table = 'attribute_values';

    public $incrementing = true;

    protected $casts = [
        'value_bool' => 'boolean',
    ];

    public function getValueAttribute(): string
    {
        return ProductAttributes::displayRow((object) [
            'option_id' => $this->attributes['option_id'] ?? null,
            'value_number' => $this->attributes['value_number'] ?? null,
            'value_date' => $this->attributes['value_date'] ?? null,
            'value_bool' => $this->attributes['value_bool'] ?? null,
            'value_text' => $this->attributes['value_text'] ?? null,
        ]);
    }

    /**
     * Kept as a raw `value` until saving (attach() builds the record through a throwaway pivot, and attribute_id may
     * not be set yet), then written into the column of the field's type.
     */
    public function setValueAttribute($value): void
    {
        $this->attributes['value'] = is_array($value) ? implode(',', $value) : (string) ($value ?? '');
    }

    protected function writePendingValue(): void
    {
        if (!array_key_exists('value', $this->attributes)) {
            return;
        }
        $raw = (string) ($this->attributes['value'] ?? '');
        unset($this->attributes['value']);
        $attribute = Attribute::withoutGlobalScopes()->with('options')->find($this->attributes['attribute_id'] ?? null);
        foreach (ProductAttributes::typedColumns($attribute->type ?? 'text', $raw, $attribute?->options) as $k => $v) {
            $this->attributes[$k] = $v;
        }
    }

    protected static function booted(): void
    {
        static::saving(function (self $pivot) {
            $pivot->writePendingValue();
            $pivot->attributes['entity_type'] = ProductAttributes::ENTITY;
            if (!array_key_exists('facility_id', $pivot->attributes) || $pivot->attributes['facility_id'] === null) {
                $pivot->attributes['facility_id'] = Product::withTrashed()->whereKey($pivot->attributes['entity_id'] ?? 0)->value('facility_id');
            }
        });
    }
}

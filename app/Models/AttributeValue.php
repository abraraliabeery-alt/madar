<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttributeValue extends Model
{
    protected $fillable = [
        'facility_id', 'attribute_id', 'entity_type', 'entity_id',
        'value_text', 'value_number', 'value_date', 'value_bool', 'option_id',
    ];

    protected $casts = [
        'value_number' => 'decimal:4',
        'value_date' => 'date',
        'value_bool' => 'boolean',
    ];

    public function attribute()
    {
        return $this->belongsTo(Attribute::class);
    }

    public function option()
    {
        return $this->belongsTo(AttributeOption::class, 'option_id');
    }

    /** The value in its natural PHP type, as a string for display and form re-fill. */
    public function display(): string
    {
        return match ($this->attribute->type ?? 'text') {
            'number' => rtrim(rtrim((string) $this->value_number, '0'), '.'),
            'date' => $this->value_date?->toDateString() ?? '',
            'boolean' => $this->value_bool === null ? '' : ($this->value_bool ? __('نعم') : __('لا')),
            'select' => $this->option?->label ?? '',
            default => (string) $this->value_text,
        };
    }
}

<?php

namespace App\Http\Resources\Integration;

use Illuminate\Http\Resources\Json\JsonResource;

/** Base for integration resources: money as strings with 2 decimals, timestamps as ISO-8601. */
abstract class IntegrationResource extends JsonResource
{
    public static $wrap = 'data';

    protected static function money($value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    protected static function date($value): ?string
    {
        if (!$value) {
            return null;
        }

        return ($value instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($value) : \Illuminate\Support\Carbon::parse($value))->toDateString();
    }

    protected static function time($value): ?string
    {
        if (!$value) {
            return null;
        }

        return ($value instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($value) : \Illuminate\Support\Carbon::parse($value))->toIso8601String();
    }

    protected function stamps(): array
    {
        return [
            'created_at' => self::time($this->resource->created_at ?? null),
            'updated_at' => self::time($this->resource->updated_at ?? null),
        ];
    }
}

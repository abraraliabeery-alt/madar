<?php

namespace App\Enums;

enum DiscountMethod: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => __('نسبة %'),
            self::Fixed => __('قيمة ثابتة'),
        };
    }
}

<?php

namespace App\Enums;

enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('مسودة'),
            self::Sent => __('مرسل'),
            self::Accepted => __('مقبول'),
            self::Rejected => __('مرفوض'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Sent => 'info',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }
}

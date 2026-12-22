<?php

namespace App\Enums;

enum ExecutionRequestPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';

    /**
     * Legacy form values sent 'normal' — unify on 'medium'.
     */
    public static function normalize(?string $value): self
    {
        return match ($value) {
            'low' => self::Low,
            'high' => self::High,
            'urgent' => self::Urgent,
            default => self::Medium,
        };
    }

    public function label(): string
    {
        return __('enums.execution_request_priority.' . $this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'secondary',
            self::Medium => 'info',
            self::High => 'warning',
            self::Urgent => 'danger',
        };
    }
}

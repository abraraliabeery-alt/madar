<?php

namespace App\Models\Concerns;

use App\Models\AccountingPeriod;
use Carbon\Carbon;

/**
 * Documents dated inside a closed or locked accounting period are frozen:
 * their financial fields can't change and they can't be deleted. Status and
 * settlement fields (e.g. paid_amount when a payment arrives later) stay free.
 *
 * Using models define periodDate() and lockedFields().
 */
trait GuardsClosedPeriods
{
    public static function bootGuardsClosedPeriods(): void
    {
        static::creating(function ($model) {
            $model->assertPeriodOpen($model->periodDate());
        });

        static::updating(function ($model) {
            $dirty = array_intersect(array_keys($model->getDirty()), $model->lockedFields());
            if ($dirty === []) {
                return;
            }
            $model->assertPeriodOpen($model->originalPeriodDate());
            $model->assertPeriodOpen($model->periodDate());
        });

        static::deleting(function ($model) {
            $model->assertPeriodOpen($model->originalPeriodDate());
        });
    }

    public static function closedPeriodFor(?int $facilityId, $date): ?AccountingPeriod
    {
        if (!$facilityId || !$date) {
            return null;
        }
        $d = Carbon::parse($date)->toDateString();

        return AccountingPeriod::where('facility_id', $facilityId)
            ->whereDate('start_date', '<=', $d)
            ->whereDate('end_date', '>=', $d)
            ->where('status', '!=', 'open')
            ->first();
    }

    public function isInClosedPeriod(): bool
    {
        return static::closedPeriodFor($this->facility_id, $this->originalPeriodDate() ?? $this->periodDate()) !== null;
    }

    protected function assertPeriodOpen($date): void
    {
        if ($this instanceof \App\Models\AccountingEntry && \App\Models\AccountingEntry::$bypassPeriodLock) {
            return;
        }
        $period = static::closedPeriodFor($this->getOriginal('facility_id') ?? $this->facility_id, $date);
        if ($period) {
            throw new \DomainException(__('هذا المستند داخل فترة محاسبية مغلقة') . ' (' . $period->period_name . ') — ' . __('ما يمكن تعديله أو حذفه. افتح الفترة أو سو قيد تسوية في فترة مفتوحة.'));
        }
    }
}

<?php

namespace App\Support\Dedicated;

/** "This deployment serves one company" (DEDICATED_FACILITY_ID). */
final class DedicatedInstance
{
    /** Set while facility:import runs, so the company row itself can be created. */
    public static bool $importing = false;

    public static function facilityId(): ?int
    {
        return config('dedicated.facility_id');
    }

    public static function enabled(): bool
    {
        return self::facilityId() !== null;
    }
}

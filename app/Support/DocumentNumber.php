<?php

namespace App\Support;

use App\Models\Facility;
use Illuminate\Support\Facades\DB;

/** Per-company document sequences: PREFIX-YYYY-0001, counted inside the company only. */
class DocumentNumber
{
    public static function next(int $facilityId, string $table, string $column, string $prefix, ?int $year = null, int $pad = 4): string
    {
        $year ??= (int) date('Y');
        $stem = "{$prefix}-{$year}-";

        return DB::transaction(function () use ($facilityId, $table, $column, $stem, $pad) {
            // Serialise numbering inside one company
            Facility::whereKey($facilityId)->lockForUpdate()->first();
            $last = DB::table($table)->where('facility_id', $facilityId)->where($column, 'like', $stem . '%')
                ->pluck($column)
                ->map(fn ($n) => (int) substr($n, strlen($stem)))
                ->max() ?? 0;

            return $stem . str_pad((string) ($last + 1), $pad, '0', STR_PAD_LEFT);
        });
    }
}

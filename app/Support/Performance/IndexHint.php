<?php

namespace App\Support\Performance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FORCE INDEX only when the index exists and the database is MySQL, so a query never breaks
 * on an install where the performance migration has not run yet.
 */
final class IndexHint
{
    private static array $known = [];

    public static function exists(string $table, string $index): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        return self::$known[$table . '.' . $index] ??= collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] === $index);
    }

    /** @template T  @param T $query  @return T */
    public static function force($query, string $table, string $index)
    {
        return self::exists($table, $index) ? $query->forceIndex($index) : $query;
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * "Does this table exist yet?" — cached per process. New features read their own tables only through
 * this guard on existing pages, so a database that has not run the latest migrations keeps working.
 */
final class SchemaGuard
{
    private static array $tables = [];

    public static function has(string $table): bool
    {
        if (!array_key_exists($table, self::$tables)) {
            try {
                self::$tables[$table] = Schema::hasTable($table);
            } catch (\Throwable) {
                self::$tables[$table] = false;
            }
        }

        return self::$tables[$table];
    }

    public static function flush(): void
    {
        self::$tables = [];
    }
}

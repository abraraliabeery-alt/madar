<?php

namespace App\Support\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A per-company counter that changes whenever its ledger changes (a line is created, edited
 * or deleted). Report results cached under the current version are therefore never stale:
 * any posting moves the version and the next request recomputes.
 *
 * Code that writes ledger lines without Eloquent (bulk imports) must call bump().
 */
final class LedgerVersion
{
    private static array $indexes = [];

    public static function key(int $facilityId): string
    {
        return 'ledger:version:' . $facilityId;
    }

    public static function get(int $facilityId): string
    {
        return (string) Cache::rememberForever(self::key($facilityId), fn () => (string) microtime(true));
    }

    public static function bump(?int $facilityId): void
    {
        if (!$facilityId) {
            return;
        }
        // A fresh random value (not an increment) so every store behaves the same
        Cache::forever(self::key($facilityId), bin2hex(random_bytes(6)));
    }

    /** Cache a ledger-derived result for this company under the current ledger version. */
    public static function remember(int $facilityId, string $name, \Closure $compute, int $ttl = 86400): mixed
    {
        return Cache::remember('ledger:' . $facilityId . ':' . $name . ':' . self::get($facilityId), $ttl, $compute);
    }

    /**
     * "accounting_entries FORCE INDEX (x)" when that index exists on MySQL, else the plain table.
     * MySQL tends to pick the short (facility_id, period_id) index for ledger aggregates and then
     * read every row; the covering index answers them from the index alone.
     */
    public static function ledgerTable(string $index): string
    {
        if (DB::getDriverName() !== 'mysql') {
            return 'accounting_entries';
        }
        self::$indexes[$index] ??= collect(Schema::getIndexes('accounting_entries'))->contains(fn ($i) => $i['name'] === $index);

        return self::$indexes[$index] ? 'accounting_entries FORCE INDEX (' . $index . ')' : 'accounting_entries';
    }
}

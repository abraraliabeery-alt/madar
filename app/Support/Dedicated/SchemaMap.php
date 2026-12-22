<?php

namespace App\Support\Dedicated;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Tables, columns and foreign keys of the current database (MySQL information_schema), plus the
 * polymorphic (*_type / *_id) pairs, used to find every row that belongs to one company.
 */
final class SchemaMap
{
    /** Framework and transient tables that never travel with a company. */
    public const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'password_reset_tokens', 'password_resets', 'personal_access_tokens', 'telescope_entries', 'telescope_entries_tags',
        'telescope_monitoring', 'pulse_values', 'pulse_entries', 'pulse_aggregates', 'report_runs', 'api_idempotency_keys'];

    /** @var array<string, array<string, array{type: string, nullable: bool}>> */
    public array $columns = [];

    /** @var array<string, list<array{column: string, table: string, ref: string}>> outgoing FKs per table */
    public array $fks = [];

    /** @var array<string, list<array{type: string, id: string}>> */
    public array $morphs = [];

    public function __construct(private ConnectionInterface $db)
    {
        if ($db->getDriverName() !== 'mysql') {
            throw new \RuntimeException('Company export/import supports MySQL only.');
        }
        $schema = $db->getDatabaseName();
        foreach ($db->select('SELECT TABLE_NAME t, COLUMN_NAME c, DATA_TYPE d, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION', [$schema]) as $r) {
            $this->columns[$r->t][$r->c] = ['type' => strtolower($r->d), 'nullable' => $r->n === 'YES'];
        }
        $views = array_column($db->select("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'VIEW'", [$schema]), 't');
        foreach ($views as $v) {
            unset($this->columns[$v]);
        }
        foreach ($db->select('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$schema]) as $r) {
            if (isset($this->columns[$r->t], $this->columns[$r->rt])) {
                $this->fks[$r->t][] = ['column' => $r->c, 'table' => $r->rt, 'ref' => $r->rc];
            }
        }
        foreach ($this->columns as $table => $cols) {
            foreach (array_keys($cols) as $c) {
                if (str_ends_with($c, '_type') && isset($cols[substr($c, 0, -5) . '_id'])) {
                    $this->morphs[$table][] = ['type' => $c, 'id' => substr($c, 0, -5) . '_id'];
                }
            }
        }
    }

    public function tables(): array
    {
        return array_values(array_diff(array_keys($this->columns), self::SKIP));
    }

    public function has(string $table, string $column): bool
    {
        return isset($this->columns[$table][$column]);
    }

    /** Table of a morph class name stored in a *_type column (null when it is not a model). */
    public static function tableOfMorph(string $type): ?string
    {
        static $cache = [];
        if (array_key_exists($type, $cache)) {
            return $cache[$type];
        }
        $class = \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel($type) ?? $type;
        try {
            $cache[$type] = class_exists($class) && is_subclass_of($class, Model::class) ? (new $class())->getTable() : null;
        } catch (\Throwable) {
            $cache[$type] = null;
        }

        return $cache[$type];
    }
}

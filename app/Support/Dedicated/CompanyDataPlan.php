<?php

namespace App\Support\Dedicated;

use Illuminate\Database\ConnectionInterface;

/**
 * Which rows of which tables belong to one company:
 *  - tenant: tables with a facility_id column (rows of that company) and the facility itself;
 *  - child:  tables without facility_id whose rows hang off tenant/child rows (FK or *_type/*_id);
 *  - parent: shared rows the company's rows point to (its users, cities, roles…), so the copy
 *            keeps every reference intact.
 * Each table gets a WHERE condition (alias "t") so rows are streamed straight from SQL.
 */
final class CompanyDataPlan
{
    /** Per-user tables that travel with each exported user. */
    private const USER_TABLES = ['user_two_factor', 'model_has_roles', 'model_has_permissions', 'role_user', 'permission_user', 'user_preferences'];

    private const MAX_DEPTH = 4;

    /** Shared across companies even though they carry a facility_id (a user's home company): copied as parents. */
    private const SHARED = ['users'];

    /** @var array<string, array{role: string, sql: string, bindings: array, depth: int}> */
    public array $tables = [];

    private int $alias = 0;

    public function __construct(public readonly SchemaMap $schema, private ConnectionInterface $db, public readonly int $facilityId)
    {
        $this->build();
    }

    private function build(): void
    {
        $fid = $this->facilityId;
        $this->tables['facilities'] = ['role' => 'tenant', 'sql' => 't.id = ?', 'bindings' => [$fid], 'depth' => 0];
        foreach ($this->schema->tables() as $t) {
            if ($t !== 'facilities' && !in_array($t, self::SHARED, true) && $this->schema->has($t, 'facility_id')) {
                $this->tables[$t] = ['role' => 'tenant', 'sql' => 't.facility_id = ?', 'bindings' => [$fid], 'depth' => 0];
            }
        }

        // children, level by level
        for ($depth = 1; $depth <= self::MAX_DEPTH; $depth++) {
            $added = false;
            foreach ($this->schema->tables() as $t) {
                if (isset($this->tables[$t]) || in_array($t, self::SHARED, true)) {
                    continue;
                }
                $conds = [];
                $bindings = [];
                foreach ($this->schema->fks[$t] ?? [] as $fk) {
                    $p = $this->tables[$fk['table']] ?? null;
                    if ($p && $p['role'] !== 'parent' && $p['depth'] < $depth && $fk['ref'] === 'id') {
                        [$sub, $b] = $this->idSubquery($fk['table'], 'id');
                        $conds[] = 't.' . $this->q($fk['column']) . ' IN (' . $sub . ')';
                        array_push($bindings, ...$b);
                    }
                }
                foreach ($this->morphTargets($t) as [$typeCol, $idCol, $type, $target]) {
                    $p = $this->tables[$target] ?? null;
                    if ($p && $p['role'] !== 'parent' && $p['depth'] < $depth && $this->schema->has($target, 'id')) {
                        [$sub, $b] = $this->idSubquery($target, 'id');
                        $conds[] = '(t.' . $this->q($typeCol) . ' = ? AND t.' . $this->q($idCol) . ' IN (' . $sub . '))';
                        array_push($bindings, $type, ...$b);
                    }
                }
                if ($conds) {
                    $this->tables[$t] = ['role' => 'child', 'sql' => '(' . implode(' OR ', $conds) . ')', 'bindings' => $bindings, 'depth' => $depth];
                    $added = true;
                }
            }
            if (!$added) {
                break;
            }
        }

        // parents (shared rows the company's rows point to) and their own parents. Their keys are
        // read into lists, so the conditions stay flat whatever the depth.
        $this->addParents(array_keys($this->tables));

        // the exported users' own security / role rows, and the roles / permissions they point to
        if (isset($this->tables['users'])) {
            [$users, $ub] = $this->idSubquery('users', 'id');
            $added = [];
            foreach (self::USER_TABLES as $t) {
                if (isset($this->tables[$t]) || !isset($this->schema->columns[$t])) {
                    continue;
                }
                if ($this->schema->has($t, 'user_id')) {
                    $this->tables[$t] = ['role' => 'child', 'sql' => 't.user_id IN (' . $users . ')', 'bindings' => $ub, 'depth' => 1];
                    $added[] = $t;
                } elseif ($this->schema->has($t, 'model_type') && $this->schema->has($t, 'model_id')) {
                    $this->tables[$t] = ['role' => 'child', 'sql' => '(t.model_type = ? AND t.model_id IN (' . $users . '))', 'bindings' => array_merge([\App\Models\User::class], $ub), 'depth' => 1];
                    $added[] = $t;
                }
            }
            $this->addParents($added);
        }
    }

    /** @var array<string, array<string, array<string, true>>> parent table => ref column => keys */
    private array $parentKeys = [];

    private function addParents(array $scan): void
    {
        for ($round = 0; $round < 10 && $scan; $round++) {
            $changed = [];
            foreach ($scan as $t) {
                $plan = $this->tables[$t];
                foreach ($this->schema->fks[$t] ?? [] as $fk) {
                    $p = $fk['table'];
                    if (in_array($p, SchemaMap::SKIP, true) || (isset($this->tables[$p]) && $this->tables[$p]['role'] !== 'parent')) {
                        continue;   // tenant/child rows are chosen by company; another company's row stays out
                    }
                    $col = $this->q($fk['column']);
                    $vals = $this->db->select('SELECT DISTINCT t.' . $col . ' v FROM ' . $this->q($t) . ' t WHERE ' . $plan['sql'] . ' AND t.' . $col . ' IS NOT NULL', $plan['bindings']);
                    foreach ($vals as $v) {
                        if (!isset($this->parentKeys[$p][$fk['ref']][(string) $v->v])) {
                            $this->parentKeys[$p][$fk['ref']][(string) $v->v] = true;
                            $changed[$p] = true;
                        }
                    }
                }
            }
            foreach (array_keys($changed) as $p) {
                $conds = [];
                foreach ($this->parentKeys[$p] as $ref => $keys) {
                    $list = implode(',', array_map(fn ($k) => ctype_digit((string) $k) ? (string) $k : $this->db->getPdo()->quote((string) $k), array_keys($keys)));
                    $conds[] = 't.' . $this->q($ref) . ' IN (' . $list . ')';
                }
                $this->tables[$p] = ['role' => 'parent', 'sql' => '(' . implode(' OR ', $conds) . ')', 'bindings' => [], 'depth' => 1];
            }
            $scan = array_keys($changed);
        }
    }


    /** "SELECT a.id FROM table a WHERE <its condition>" with a fresh alias. */
    public function idSubquery(string $table, string $column): array
    {
        return $this->columnSubquery($table, $column);
    }

    public function columnSubquery(string $table, string $column): array
    {
        $plan = $this->tables[$table];
        $a = 'x' . (++$this->alias);

        return ['SELECT ' . $a . '.' . $this->q($column) . ' FROM ' . $this->q($table) . ' ' . $a . ' WHERE ' . $this->realias($plan['sql'], $a), $plan['bindings']];
    }

    /** "*_type" values in a table that name a model, with the model's table. */
    private function morphTargets(string $table): array
    {
        $out = [];
        foreach ($this->schema->morphs[$table] ?? [] as $m) {
            foreach ($this->db->table($table)->distinct()->limit(200)->pluck($m['type']) as $type) {
                if (is_string($type) && ($target = SchemaMap::tableOfMorph($type)) && isset($this->schema->columns[$target])) {
                    $out[] = [$m['type'], $m['id'], $type, $target];
                }
            }
        }

        return $out;
    }

    /** Points a condition written for alias "t" at another alias (inner subqueries keep theirs). */
    private function realias(string $sql, string $alias): string
    {
        return preg_replace('/(?<![A-Za-z0-9_])t\./', $alias . '.', $sql);
    }

    public function q(string $id): string
    {
        return '`' . str_replace('`', '``', $id) . '`';
    }

    public function count(string $table): int
    {
        $p = $this->tables[$table];

        return (int) $this->db->selectOne('SELECT COUNT(*) c FROM ' . $this->q($table) . ' t WHERE ' . $p['sql'], $p['bindings'])->c;
    }

    /**
     * References from the company's rows to rows that will not be in the export (another company's
     * row, or a row that no longer exists): reported, never silently copied.
     */
    public function danglingReferences(): array
    {
        $out = [];
        foreach ($this->tables as $t => $plan) {
            foreach ($this->schema->fks[$t] ?? [] as $fk) {
                if (!isset($this->tables[$fk['table']])) {
                    continue;
                }
                [$sub, $b] = $this->columnSubquery($fk['table'], $fk['ref']);
                $n = (int) $this->db->selectOne('SELECT COUNT(*) c FROM ' . $this->q($t) . ' t WHERE ' . $plan['sql'] . ' AND t.' . $this->q($fk['column']) . ' IS NOT NULL AND t.' . $this->q($fk['column']) . ' NOT IN (' . $sub . ')',
                    array_merge($plan['bindings'], $b))->c;
                if ($n > 0) {
                    $out[] = ['table' => $t, 'column' => $fk['column'], 'references' => $fk['table'], 'rows' => $n];
                }
            }
        }

        return $out;
    }
}

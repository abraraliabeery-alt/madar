<?php

namespace App\Support\Dedicated;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Loads a company export into this database, all or nothing:
 *  1. checks the package (checksums, format, APP_KEY fingerprint, that every table/column exists);
 *  2. inserts every row with its original id inside one transaction; a row that already exists
 *     identically is skipped, a different row under the same id is a conflict;
 *  3. checks that no reference points to a missing row afterwards;
 *  4. commits (or rolls back on any error, and always on a dry run), then copies the files.
 */
final class CompanyImporter
{
    private ConnectionInterface $db;

    public array $report = ['tables' => [], 'warnings' => [], 'errors' => [], 'files' => 0];

    public function __construct(private string $dir, ?ConnectionInterface $db = null)
    {
        $this->db = $db ?? DB::connection();
    }

    public function manifest(): array
    {
        $m = json_decode((string) @file_get_contents($this->dir . '/manifest.json'), true);
        if (!is_array($m) || ($m['format'] ?? null) !== CompanyExporter::FORMAT) {
            throw new \RuntimeException('Not a company export (manifest.json missing or unknown format).');
        }

        return $m;
    }

    /** Package checks that need no database writes. */
    public function verify(bool $allowKeyMismatch = false): array
    {
        $m = $this->manifest();
        $schema = new SchemaMap($this->db);
        foreach ($m['tables'] as $t => $info) {
            $file = $this->dir . '/data/' . $t . '.jsonl';
            if (!is_file($file) || hash_file('sha256', $file) !== $info['sha256']) {
                $this->report['errors'][] = "Checksum mismatch or missing data file: {$t}";
                continue;
            }
            if (!isset($schema->columns[$t])) {
                $this->report['errors'][] = "Table {$t} does not exist here (run the migrations first).";
                continue;
            }
            $missing = array_diff($info['columns'], array_keys($schema->columns[$t]));
            if ($missing) {
                $this->report['errors'][] = "Table {$t} lacks columns: " . implode(', ', $missing);
            }
        }
        foreach ($m['files'] as $f) {
            $p = $this->dir . '/files/' . $f['disk'] . '/' . $f['path'];
            if (str_contains($f['path'], '..') || !is_file($p) || hash_file('sha256', $p) !== $f['sha256']) {
                $this->report['errors'][] = "File missing or altered: {$f['disk']}/{$f['path']}";
            }
        }
        if (($m['app_key_fingerprint'] ?? null) !== CompanyExporter::keyFingerprint()) {
            $msg = 'APP_KEY differs from the source: encrypted fields (integration secrets, 2FA, SSO) will not open. Copy the source APP_KEY to this instance.';
            $allowKeyMismatch ? $this->report['warnings'][] = $msg : $this->report['errors'][] = $msg;
        }
        $here = $this->db->table('migrations')->pluck('migration')->all();
        if ($behind = array_diff($m['migrations'], $here)) {
            $this->report['errors'][] = count($behind) . ' migrations of the source have not run here (e.g. ' . reset($behind) . '). Run php artisan migrate first.';
        }
        foreach ($m['dangling'] ?? [] as $d) {
            $this->report['warnings'][] = "Source had {$d['rows']} {$d['table']}.{$d['column']} values pointing outside the company; they stay as they are.";
        }

        return $this->report;
    }

    public function import(bool $dryRun = false, bool $allowKeyMismatch = false, ?callable $progress = null): array
    {
        $this->verify($allowKeyMismatch);
        if ($this->report['errors']) {
            return $this->report;
        }
        $m = $this->manifest();
        $schema = new SchemaMap($this->db);
        $fkChecks = $this->checkedForeignKeys($schema, array_keys($m['tables']));
        $before = $this->orphanCounts($fkChecks);

        $this->db->statement('SET FOREIGN_KEY_CHECKS=0');
        $this->db->beginTransaction();
        try {
            foreach ($m['tables'] as $t => $info) {
                $this->importTable($t, $info, $schema);
                $progress && $progress($t, $this->report['tables'][$t]);
            }
            foreach ($this->orphanCounts($fkChecks) as $key => $n) {
                if ($n > ($before[$key] ?? 0)) {
                    $this->report['errors'][] = 'Broken references after import: ' . $key . ' (' . ($n - ($before[$key] ?? 0)) . ' rows)';
                }
            }
            if ($dryRun || $this->report['errors']) {
                $this->db->rollBack();
            } else {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $this->report['errors'][] = $e->getMessage();
        } finally {
            $this->db->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        if (!$dryRun && !$this->report['errors']) {
            foreach ($m['files'] as $f) {
                $stream = fopen($this->dir . '/files/' . $f['disk'] . '/' . $f['path'], 'r');
                Storage::disk($f['disk'])->writeStream($f['path'], $stream);
                is_resource($stream) && fclose($stream);
                $this->report['files']++;
            }
            \App\Support\Performance\LedgerVersion::bump((int) $m['facility']['id']);
        }
        $this->report['committed'] = !$dryRun && !$this->report['errors'];

        return $this->report;
    }

    private function importTable(string $t, array $info, SchemaMap $schema): void
    {
        $stats = ['inserted' => 0, 'identical' => 0, 'conflicts' => 0];
        $hasId = $schema->has($t, 'id');
        $fh = fopen($this->dir . '/data/' . $t . '.jsonl', 'r');
        $batch = [];
        $flush = function () use (&$batch, &$stats, $t, $info, $hasId) {
            if (!$batch) {
                return;
            }
            if (!$hasId) {
                $stats['inserted'] += $this->db->table($t)->insertOrIgnore($batch);
                $batch = [];

                return;
            }
            $existing = $this->db->table($t)->whereIn('id', array_column($batch, 'id'))->get()->keyBy('id');
            $new = [];
            foreach ($batch as $row) {
                $cur = $existing->get($row['id']);
                if (!$cur) {
                    $new[] = $row;
                } elseif ($this->same((array) $cur, $row)) {
                    $stats['identical']++;
                } else {
                    $stats['conflicts']++;
                    // a company row, or a user, must not land on someone else's record; shared lists (cities…) keep this instance's
                    if ($info['role'] !== 'parent' || $t === 'users') {
                        if ($stats['conflicts'] <= 3) {
                            $this->report['errors'][] = "{$t} #{$row['id']} already exists here with different data.";
                        }
                    } elseif ($stats['conflicts'] <= 3) {
                        $this->report['warnings'][] = "{$t} #{$row['id']} differs here; this instance's row is kept.";
                    }
                }
            }
            foreach (array_chunk($new, 500) as $chunk) {
                $this->db->table($t)->insert($chunk);
            }
            $stats['inserted'] += count($new);
            $batch = [];
        };
        while (($line = fgets($fh)) !== false) {
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            foreach ($row as $k => $v) {
                if (is_array($v) && isset($v['__b64'])) {
                    $row[$k] = base64_decode($v['__b64']);
                }
            }
            $batch[] = $row;
            if (count($batch) >= 1000) {
                $flush();
            }
        }
        $flush();
        fclose($fh);
        $this->report['tables'][$t] = $stats;
    }

    private function same(array $a, array $b): bool
    {
        foreach ($b as $k => $v) {
            $x = $a[$k] ?? null;
            if ($x === null || $v === null ? $x !== $v : (is_numeric($x) && is_numeric($v) ? (float) $x != (float) $v : (string) $x !== (string) $v)) {
                return false;
            }
        }

        return true;
    }

    /** FKs from the imported tables (references with ON DELETE rules are real FKs in MySQL). */
    private function checkedForeignKeys(SchemaMap $schema, array $tables): array
    {
        $out = [];
        foreach ($tables as $t) {
            foreach ($schema->fks[$t] ?? [] as $fk) {
                $out[$t . '.' . $fk['column'] . '->' . $fk['table']] = [$t, $fk['column'], $fk['table'], $fk['ref']];
            }
        }

        return $out;
    }

    private function orphanCounts(array $fks): array
    {
        $q = fn ($s) => '`' . str_replace('`', '``', $s) . '`';
        $out = [];
        foreach ($fks as $key => [$t, $col, $p, $ref]) {
            $out[$key] = (int) $this->db->selectOne('SELECT COUNT(*) c FROM ' . $q($t) . ' a LEFT JOIN ' . $q($p) . ' b ON b.' . $q($ref) . ' = a.' . $q($col)
                . ' WHERE a.' . $q($col) . ' IS NOT NULL AND b.' . $q($ref) . ' IS NULL')->c;
        }

        return $out;
    }
}

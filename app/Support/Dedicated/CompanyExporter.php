<?php

namespace App\Support\Dedicated;

use App\Models\Facility;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Writes one company to a folder: manifest.json (counts, checksums, schema, key fingerprint),
 * data/<table>.jsonl (one row per line, ordered by id) and files/<disk>/<path> for every stored
 * file its rows reference.
 */
final class CompanyExporter
{
    public const FORMAT = 1;

    private const FILE_DISKS = ['public', 'local'];

    private const FILE_PATTERN = '/^\/?(storage\/)?[A-Za-z0-9_\-\/. ]{1,250}\.(pdf|png|jpe?g|gif|webp|svg|bmp|tiff?|heic|docx?|xlsx?|pptx?|csv|txt|zip|rar|dwg|dxf|mp4|mov|mp3|xml|json|xer|mpp|kml|geojson)$/i';

    private ConnectionInterface $db;

    /** @var array<string, array{disk: string, path: string}> */
    private array $files = [];

    public function __construct(private int $facilityId, ?ConnectionInterface $db = null)
    {
        $this->db = $db ?? DB::connection();
    }

    public function plan(): CompanyDataPlan
    {
        return new CompanyDataPlan(new SchemaMap($this->db), $this->db, $this->facilityId);
    }

    /** Counts and integrity findings only; nothing is written. */
    public function dryRun(): array
    {
        $plan = $this->plan();
        $tables = [];
        foreach ($plan->tables as $t => $p) {
            $n = $plan->count($t);
            if ($n > 0) {
                $tables[$t] = ['role' => $p['role'], 'rows' => $n];
            }
        }

        return ['facility' => $this->facilitySummary(), 'tables' => $tables, 'dangling' => $plan->danglingReferences()];
    }

    public function export(string $dir, ?callable $progress = null): array
    {
        $plan = $this->plan();
        if (is_dir($dir) && count(scandir($dir)) > 2) {
            throw new \RuntimeException("Target folder is not empty: {$dir}");
        }
        @mkdir($dir . '/data', 0775, true);

        $tables = [];
        foreach ($plan->tables as $t => $p) {
            $file = $dir . '/data/' . $t . '.jsonl';
            $fh = fopen($file, 'w');
            $rows = 0;
            foreach ($this->rows($plan, $t) as $row) {
                $this->collectFiles($row);
                fwrite($fh, json_encode($this->encodeRow($row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
                $rows++;
            }
            fclose($fh);
            if ($rows === 0) {
                unlink($file);
                continue;
            }
            $tables[$t] = ['role' => $p['role'], 'rows' => $rows, 'sha256' => hash_file('sha256', $file), 'columns' => array_keys($plan->schema->columns[$t])];
            $progress && $progress($t, $rows);
        }

        $files = [];
        foreach ($this->files as ['disk' => $disk, 'path' => $path]) {
            $target = $dir . '/files/' . $disk . '/' . $path;
            @mkdir(dirname($target), 0775, true);
            $in = Storage::disk($disk)->readStream($path);
            $out = fopen($target, 'w');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            $files[] = ['disk' => $disk, 'path' => $path, 'size' => filesize($target), 'sha256' => hash_file('sha256', $target)];
        }

        $manifest = [
            'format' => self::FORMAT,
            'exported_at' => now()->toIso8601String(),
            'app' => config('app.name'),
            'facility' => $this->facilitySummary(),
            // encrypted columns (secrets, tokens) only open with the same APP_KEY on the target
            'app_key_fingerprint' => self::keyFingerprint(),
            'migrations' => $this->db->table('migrations')->orderBy('id')->pluck('migration')->all(),
            'tables' => $tables,
            'files' => $files,
            'dangling' => $plan->danglingReferences(),
        ];
        file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $manifest;
    }

    public static function keyFingerprint(): string
    {
        return substr(hash('sha256', 'aqar-export|' . config('app.key')), 0, 16);
    }

    /** Rows in primary-key order, read in pages (tables without an id are read whole). */
    private function rows(CompanyDataPlan $plan, string $table): \Generator
    {
        $p = $plan->tables[$table];
        $hasId = $plan->schema->has($table, 'id');
        $base = 'SELECT t.* FROM ' . $plan->q($table) . ' t WHERE ' . $p['sql'];
        if (!$hasId) {
            foreach ($this->db->cursor($base, $p['bindings']) as $row) {
                yield (array) $row;
            }

            return;
        }
        $last = null;
        do {
            $sql = $base . ($last !== null ? ' AND t.id > ?' : '') . ' ORDER BY t.id LIMIT 2000';
            $page = $this->db->select($sql, $last !== null ? array_merge($p['bindings'], [$last]) : $p['bindings']);
            foreach ($page as $row) {
                $row = (array) $row;
                $last = $row['id'];
                yield $row;
            }
        } while (count($page) === 2000);
    }

    private function encodeRow(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
                $row[$k] = ['__b64' => base64_encode($v)];
            }
        }

        return $row;
    }

    private function collectFiles(array $row): void
    {
        foreach ($row as $v) {
            if (!is_string($v) || $v === '' || strlen($v) > 20000) {
                continue;
            }
            $candidates = [$v];
            if (($v[0] === '[' || $v[0] === '{') && is_array($decoded = json_decode($v, true))) {
                $candidates = [];
                array_walk_recursive($decoded, function ($x) use (&$candidates) {
                    if (is_string($x)) {
                        $candidates[] = $x;
                    }
                });
            }
            foreach ($candidates as $c) {
                if (!preg_match(self::FILE_PATTERN, $c)) {
                    continue;
                }
                $path = preg_replace('#^/?(storage/)?#', '', $c);
                if (str_contains($path, '..')) {
                    continue;
                }
                if (isset($this->files[$path])) {
                    continue;
                }
                foreach (self::FILE_DISKS as $disk) {
                    if (Storage::disk($disk)->exists($path)) {
                        $this->files[$path] = ['disk' => $disk, 'path' => $path];
                        break;
                    }
                }
            }
        }
    }

    private function facilitySummary(): array
    {
        $f = Facility::find($this->facilityId);
        if (!$f) {
            throw new \RuntimeException("Company #{$this->facilityId} not found");
        }

        return ['id' => $f->id, 'name' => $f->name, 'slug' => $f->slug];
    }
}

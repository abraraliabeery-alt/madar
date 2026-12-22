<?php

namespace App\Console\Commands;

use App\Support\Dedicated\CompanyExporter;
use Illuminate\Console\Command;

/** Exports one company (all its rows across tables, plus its stored files) to a folder or zip. */
class FacilityExport extends Command
{
    protected $signature = 'facility:export {facility : company id}
        {--dir= : output folder (default storage/app/exports/company-<id>-<time>)}
        {--zip : also pack the folder into a .zip next to it}
        {--dry-run : only count rows and check references, write nothing}';

    protected $description = 'Export one company with all its data and files (for a dedicated instance or a backup)';

    public function handle(): int
    {
        $id = (int) $this->argument('facility');
        $exporter = new CompanyExporter($id);

        if ($this->option('dry-run')) {
            $r = $exporter->dryRun();
            $this->info("Company #{$id}: {$r['facility']['name']}");
            $this->table(['table', 'role', 'rows'], collect($r['tables'])->map(fn ($v, $k) => [$k, $v['role'], number_format($v['rows'])])->values());
            $this->line('Total rows: ' . number_format(array_sum(array_column($r['tables'], 'rows'))));
            $this->reportDangling($r['dangling']);

            return self::SUCCESS;
        }

        $dir = $this->option('dir') ?: storage_path('app/exports/company-' . $id . '-' . now()->format('Ymd-His'));
        $m = $exporter->export($dir, fn ($t, $n) => $this->line(sprintf('  %-40s %s', $t, number_format($n))));
        $this->info('Exported ' . number_format(array_sum(array_column($m['tables'], 'rows'))) . ' rows in ' . count($m['tables']) . ' tables and ' . count($m['files']) . " files to {$dir}");
        $this->reportDangling($m['dangling']);

        if ($this->option('zip')) {
            $zipPath = rtrim($dir, '/\\') . '.zip';
            $zip = new \ZipArchive();
            $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $zip->addFile($file->getPathname(), ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/'));
            }
            $zip->close();
            $this->info("Zip: {$zipPath}");
        }
        $this->warn('The export holds the company\'s data, user password hashes and encrypted secrets: keep it somewhere private.');

        return self::SUCCESS;
    }

    private function reportDangling(array $dangling): void
    {
        foreach ($dangling as $d) {
            $this->warn("  {$d['rows']} rows of {$d['table']}.{$d['column']} point to {$d['references']} rows outside this company (kept as they are).");
        }
    }
}

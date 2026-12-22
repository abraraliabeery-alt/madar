<?php

namespace App\Console\Commands;

use App\Support\Dedicated\CompanyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Imports a company export (folder or .zip) into this database: verified, all or nothing. */
class FacilityImport extends Command
{
    protected $signature = 'facility:import {path : export folder or .zip}
        {--dry-run : run the whole import inside a transaction, report, and roll back}
        {--allow-key-mismatch : import even if APP_KEY differs (encrypted fields will not open)}
        {--force : do not ask for confirmation}';

    protected $description = 'Import a company export with integrity checks (use --dry-run first)';

    public function handle(): int
    {
        $path = $this->argument('path');
        $tmp = null;
        if (is_file($path) && str_ends_with(strtolower($path), '.zip')) {
            $tmp = storage_path('app/tmp-import-' . bin2hex(random_bytes(4)));
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                $this->error('Cannot open the zip file.');

                return self::FAILURE;
            }
            // refuse entries that would escape the folder
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
                    $this->error("Unsafe path in zip: {$name}");

                    return self::FAILURE;
                }
            }
            $zip->extractTo($tmp);
            $zip->close();
            $path = $tmp;
        }

        try {
            $importer = new CompanyImporter($path);
            $m = $importer->manifest();
            $this->info("Company #{$m['facility']['id']} {$m['facility']['name']} — exported {$m['exported_at']}, "
                . number_format(array_sum(array_column($m['tables'], 'rows'))) . ' rows, ' . count($m['files']) . ' files');
            $dry = (bool) $this->option('dry-run');
            if (!$dry && !$this->option('force') && !$this->confirm('Import into database "' . \DB::getDatabaseName() . '"?')) {
                return self::FAILURE;
            }

            $r = $importer->import($dry, (bool) $this->option('allow-key-mismatch'));
            if ($r['tables']) {
                $this->table(['table', 'inserted', 'identical', 'conflicts'], collect($r['tables'])->map(fn ($s, $t) => [$t, $s['inserted'], $s['identical'], $s['conflicts']])->values());
            }
            foreach ($r['warnings'] as $w) {
                $this->warn($w);
            }
            foreach ($r['errors'] as $e) {
                $this->error($e);
            }
            if ($r['errors']) {
                $this->error('Nothing was imported.');

                return self::FAILURE;
            }
            $this->info($dry ? 'Dry run passed: the import would succeed. Nothing was written.' : "Imported. {$r['files']} files copied.");

            return self::SUCCESS;
        } finally {
            if ($tmp) {
                File::deleteDirectory($tmp);
            }
        }
    }
}

<?php

namespace App\Jobs\Cloud;

use App\Integrations\Contracts\CloudDrive;
use App\Integrations\Support\ConnectionContext;
use App\Models\Integration\IntegrationConnection;
use App\Support\Dedicated\CompanyExporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;

/** Full company export (same package as facility:export) zipped and uploaded to <root>/Backups. */
class BackupCompanyToCloud implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 7200;

    public function __construct(public int $connectionId)
    {
    }

    public function uniqueId(): string
    {
        return 'cloud-backup-' . $this->connectionId;
    }

    public function handle(): void
    {
        $c = IntegrationConnection::find($this->connectionId);
        $p = $c?->providerInstance();
        if (!$c || !$c->enabled || !$p instanceof CloudDrive) {
            return;
        }
        $stamp = now()->format('Ymd-His');
        $dir = storage_path('app/private/cloud-backups/' . $c->facility_id . '-' . $stamp);
        $zip = $dir . '.zip';
        try {
            (new CompanyExporter((int) $c->facility_id))->export($dir);
            $z = new \ZipArchive();
            $z->open($zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach (File::allFiles($dir) as $f) {
                $z->addFile($f->getPathname(), ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/'));
            }
            $z->close();
            $p->upload(ConnectionContext::forConnection($c, $p), ['Backups'], 'company-' . $c->facility_id . '-' . $stamp . '.zip', $zip, 'application/zip');
            $c->forceFill(['last_sync_at' => now(), 'last_sync_result' => ['ok' => true, 'backup' => basename($zip), 'bytes' => filesize($zip)]])->save();
        } finally {
            File::deleteDirectory($dir);   // the backup holds the whole company: never keep a local copy
            File::delete($zip);
        }
    }
}

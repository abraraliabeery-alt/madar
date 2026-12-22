<?php

namespace App\Jobs\Cloud;

use App\Integrations\Contracts\CloudDrive;
use App\Integrations\Support\ConnectionContext;
use App\Models\Integration\IntegrationConnection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Uploads the company's project document revisions that are not on the drive yet:
 * <root>/<project>/<document code - title>/R<rev> - <file>. Only the owning company's documents.
 */
class SyncProjectDocumentsToCloud implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 3600;

    public array $backoff = [60, 300];

    public const BATCH = 200;

    public function __construct(public int $connectionId)
    {
    }

    public function uniqueId(): string
    {
        return 'cloud-docs-' . $this->connectionId;
    }

    public function handle(): void
    {
        $c = IntegrationConnection::find($this->connectionId);
        $p = $c?->providerInstance();
        if (!$c || !$c->enabled || !$p instanceof CloudDrive) {
            return;
        }
        $ctx = ConnectionContext::forConnection($c, $p);
        $locale = app()->getLocale();
        $rows = DB::table('workspace_document_revisions as r')
            ->join('workspace_documents as d', 'd.id', '=', 'r.workspace_document_id')
            ->join('products as p', 'p.id', '=', 'd.product_id')
            ->leftJoin('product_translations as pt', fn ($j) => $j->on('pt.product_id', '=', 'p.id')->where('pt.locale', $locale))
            ->leftJoin('cloud_sync_items as s', fn ($j) => $j->on('s.source_id', '=', 'r.id')->where('s.source_type', 'workspace_revision')->where('s.integration_connection_id', $c->id))
            ->where('d.owner_facility_id', $c->facility_id)->where('p.facility_id', $c->facility_id)->whereNull('s.id')
            ->orderBy('r.id')->limit(self::BATCH)
            ->get(['r.id', 'r.revision', 'r.path', 'r.original_name', 'r.mime_type', 'd.code', 'd.title', 'p.id as project_id', 'pt.title as project']);
        $failed = 0;
        foreach ($rows as $r) {
            if (!Storage::disk('local')->exists($r->path)) {
                continue;
            }
            try {
                $remote = $p->upload($ctx, [
                    ($r->project ?: 'Project') . ' #' . $r->project_id,
                    trim(($r->code ? $r->code . ' - ' : '') . $r->title),
                ], 'R' . $r->revision . ' - ' . ($r->original_name ?: basename($r->path)), Storage::disk('local')->path($r->path), $r->mime_type ?: 'application/octet-stream');
                DB::table('cloud_sync_items')->insert(['integration_connection_id' => $c->id, 'source_type' => 'workspace_revision', 'source_id' => $r->id,
                    'remote_id' => mb_substr($remote, 0, 255), 'size_bytes' => Storage::disk('local')->size($r->path), 'synced_at' => now()]);
            } catch (\Throwable $e) {
                $failed++;
                if ($failed >= 5) {
                    throw $e;   // the drive is failing: let the queue retry later
                }
            }
        }
        $c->forceFill(['last_sync_at' => now(), 'last_sync_result' => ['ok' => $failed === 0, 'uploaded' => $rows->count() - $failed, 'failed' => $failed]])->save();
        if ($rows->count() === self::BATCH) {
            self::dispatch($this->connectionId)->delay(5);   // more to go
        }
    }
}

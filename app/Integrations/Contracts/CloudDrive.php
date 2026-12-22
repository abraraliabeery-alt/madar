<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;

/** A cloud drive the company signs into (Google Drive, OneDrive / SharePoint) used as a sync and backup target. */
interface CloudDrive
{
    /**
     * Upload (create or replace) one file under a folder path like ['Madar', 'Project X', 'Drawings'].
     * Large files are streamed from $localPath. Returns the remote file id.
     */
    public function upload(ConnectionContext $context, array $folders, string $name, string $localPath, string $mime = 'application/octet-stream'): string;
}

<?php

namespace App\Support\DataImport;

use App\Models\Facility;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The company, the user, the wizard options, and the batch whose records are being tracked. */
final class ImportContext
{
    public ?int $batchId = null;

    public function __construct(public Facility $facility, public User $user, public array $options = [])
    {
    }

    public function fid(): int
    {
        return (int) $this->facility->id;
    }

    public function track(string $table, int $id): void
    {
        DB::table('import_batch_records')->insert(['import_batch_id' => $this->batchId, 'record_table' => $table, 'record_id' => $id]);
    }
}

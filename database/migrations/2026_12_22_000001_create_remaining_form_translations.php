<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-locale texts for the registries and workspace documents that kept a single
 * text column: edited with the translations-repeater, the main column stays a display snapshot.
 * table => [parent table, fk, [required string columns], [optional text columns]]
 */
return new class extends Migration
{
    private const TABLES = [
        'lead_translations' => ['leads', 'lead_id', ['name'], ['notes']],
        'owner_translations' => ['owners', 'owner_id', ['name'], ['contact_person', 'address', 'notes']],
        'facility_tender_translations' => ['facility_tenders', 'facility_tender_id', ['title'], []],
        'material_submittal_translations' => ['material_submittals', 'material_submittal_id', ['title'], ['description', 'manufacturer']],
        'maintenance_request_translations' => ['maintenance_requests', 'maintenance_request_id', ['title'], ['description']],
        'workspace_rfi_translations' => ['workspace_rfis', 'workspace_rfi_id', ['subject', 'question'], ['answer']],
        'workspace_correspondence_translations' => ['workspace_correspondences', 'workspace_correspondence_id', ['subject'], ['body']],
        'workspace_document_translations' => ['workspace_documents', 'workspace_document_id', ['title'], []],
        'accounting_period_translations' => ['accounting_periods', 'accounting_period_id', ['period_name'], ['notes']],
        'journal_entry_translations' => ['journal_entries', 'journal_entry_id', [], ['description']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$parent, $fk, $required, $optional]) {
            if (Schema::hasTable($table)) {
                continue;
            }
            Schema::create($table, function (Blueprint $t) use ($table, $parent, $fk, $required, $optional) {
                $t->id();
                $t->foreignId($fk)->constrained($parent, 'id', substr($table, 0, 40) . '_fk')->cascadeOnDelete();
                $t->string('locale', 10);
                foreach ($required as $col) {
                    $t->string($col, 500)->nullable();
                }
                foreach ($optional as $col) {
                    $t->text($col)->nullable();
                }
                $t->timestamps();
                $t->unique([$fk, 'locale'], substr($table, 0, 40) . '_loc_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};

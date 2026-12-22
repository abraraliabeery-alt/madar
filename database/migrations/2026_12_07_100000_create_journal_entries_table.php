<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal header (رأس القيد): every ledger line belongs to one journal with a gap-free
 * number per company and year (JV-2026-000001). Existing lines get a header grouped by
 * their source document and date.
 */
return new class extends Migration
{
    public function up(): void
    {
        // guarded so a half-applied earlier run (tables created, backfill failed) can continue
        if (!Schema::hasTable('journal_sequences')) {
        Schema::create('journal_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['facility_id', 'year']);
        });
        }

        if (!Schema::hasTable('journal_entries')) {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('number', 30)->nullable();            // JV-YYYY-000001, given when posted
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('seq')->nullable();
            $table->date('entry_date');
            $table->text('description')->nullable();
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('source', 20)->default('system');     // manual | system | auto | backfill | closing | opening
            $table->string('status', 20)->default('posted');     // draft | posted | reversed
            $table->unsignedBigInteger('cost_center_id')->nullable()->index();
            $table->decimal('total_debit', 16, 2)->default(0);
            $table->decimal('total_credit', 16, 2)->default(0);
            $table->json('draft_lines')->nullable();              // lines of a draft (not in the ledger yet)
            $table->unsignedBigInteger('reversal_of_id')->nullable()->index();
            $table->unsignedBigInteger('reversed_by_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'reference_type', 'reference_id']);
            $table->index(['facility_id', 'entry_date']);
        });
        }

        if (!Schema::hasColumn('accounting_entries', 'journal_entry_id')) {
            Schema::table('accounting_entries', function (Blueprint $table) {
                $table->unsignedBigInteger('journal_entry_id')->nullable()->after('id')->index();
            });
        }

        $this->backfill();
    }

    /** One header per (company, source document, date) for the lines already in the ledger. */
    private function backfill(): void
    {
        $groups = DB::table('accounting_entries')->whereNull('journal_entry_id')
            ->leftJoin('payments', fn ($j) => $j->on('payments.id', '=', 'accounting_entries.reference_id')->where('accounting_entries.reference_type', '=', 'payment'))
            ->leftJoin('contracts as p_contracts', 'p_contracts.id', '=', 'payments.contract_id')
            ->leftJoin('contracts as ae_contracts', fn ($j) => $j->on('ae_contracts.id', '=', 'accounting_entries.reference_id')->where('accounting_entries.reference_type', '=', 'contract'))
            ->leftJoin('invoices as ae_invoices', fn ($j) => $j->on('ae_invoices.id', '=', 'accounting_entries.reference_id')->where('accounting_entries.reference_type', '=', 'invoice'))
            ->selectRaw("COALESCE(accounting_entries.facility_id, payments.facility_id, p_contracts.facility_id, ae_contracts.facility_id, ae_invoices.facility_id) AS fac,
                accounting_entries.reference_type, accounting_entries.reference_id, accounting_entries.entry_date,
                MIN(accounting_entries.id) AS first_id, MIN(accounting_entries.created_by) AS created_by,
                SUM(CASE WHEN accounting_entries.entry_type = 'debit' THEN accounting_entries.amount ELSE 0 END) AS d,
                SUM(CASE WHEN accounting_entries.entry_type = 'credit' THEN accounting_entries.amount ELSE 0 END) AS c")
            ->groupBy('fac', 'accounting_entries.reference_type', 'accounting_entries.reference_id', 'accounting_entries.entry_date')
            ->orderBy('entry_date')->orderBy('first_id')
            ->get();
        // old lines whose company can not be resolved to an existing facility are left as they were
        $facilityIds = DB::table('facilities')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $groups = $groups->filter(fn ($g) => $g->fac !== null && in_array((int) $g->fac, $facilityIds, true));

        $seq = [];
        foreach ($groups as $g) {
            $g->facility_id = $g->fac;
            $year = (int) substr((string) $g->entry_date, 0, 4);
            $key = $g->facility_id . '-' . $year;
            // continue after any journal a half-applied earlier run already numbered (0 on a fresh database)
            $seq[$key] = ($seq[$key] ?? (int) DB::table('journal_entries')->where('facility_id', $g->facility_id)->where('year', $year)->max('seq')) + 1;
            $description = DB::table('accounting_entries')->where('id', $g->first_id)->value('description');
            $id = DB::table('journal_entries')->insertGetId([
                'facility_id' => $g->facility_id,
                'number' => 'JV-' . $year . '-' . str_pad((string) $seq[$key], 6, '0', STR_PAD_LEFT),
                'year' => $year,
                'seq' => $seq[$key],
                'entry_date' => $g->entry_date,
                'description' => $description,
                'reference_type' => $g->reference_type,
                'reference_id' => $g->reference_id,
                'source' => 'backfill',
                'status' => 'posted',
                'total_debit' => round((float) $g->d, 2),
                'total_credit' => round((float) $g->c, 2),
                'created_by' => $g->created_by,
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // lines that already had the company keep it; resolved old lines get it set, then all are linked
            $base = fn () => DB::table('accounting_entries')->whereNull('journal_entry_id')->where('entry_date', $g->entry_date);
            $link = function ($q) use ($g) {
                $g->reference_type === null ? $q->whereNull('reference_type') : $q->where('reference_type', $g->reference_type);
                $g->reference_id === null ? $q->whereNull('reference_id') : $q->where('reference_id', $g->reference_id);

                return $q;
            };
            $link($base()->where('facility_id', $g->facility_id))->update(['journal_entry_id' => $id]);
            $link($base()->whereNull('facility_id'))->update(['facility_id' => $g->facility_id, 'journal_entry_id' => $id]);
        }
        foreach ($seq as $key => $last) {
            [$facility, $year] = explode('-', $key);
            $existing = DB::table('journal_sequences')->where('facility_id', $facility)->where('year', $year)->value('last_number');
            DB::table('journal_sequences')->updateOrInsert(['facility_id' => $facility, 'year' => $year], [
                'last_number' => max((int) $existing, $last), 'updated_at' => now(),
            ] + ($existing === null ? ['created_at' => now()] : []));
        }
    }

    public function down(): void
    {
        Schema::table('accounting_entries', fn (Blueprint $t) => $t->dropColumn('journal_entry_id'));
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('journal_sequences');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zakat (الزكاة): one assessment per company and fiscal year, computed from the
 * ledger, reviewed (lines can be overridden) and posted as Dr zakat expense /
 * Cr zakat payable. The facility gets the Saudi/GCC ownership share: zakat is
 * due on that share only (the rest pays income tax — out of scope here).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('zakat_assessments')) {
            Schema::create('zakat_assessments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->unsignedSmallInteger('fiscal_year');
                $table->date('period_start');
                $table->date('period_end');
                $table->string('method', 20)->default('gregorian'); // gregorian (2.5775%) | hijri (2.5%)
                $table->decimal('rate', 8, 6);
                $table->json('lines');               // computed figures, key => amount
                $table->json('overrides')->nullable(); // user corrections, key => amount
                $table->decimal('adjusted_net_profit', 18, 2)->default(0);
                $table->decimal('zakat_base', 18, 2)->default(0);
                $table->decimal('saudi_share_pct', 6, 3)->default(100);
                $table->decimal('zakatable_base', 18, 2)->default(0);
                $table->decimal('zakat_due', 18, 2)->default(0);
                $table->string('status', 20)->default('draft'); // draft | posted
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->timestamp('posted_at')->nullable();
                $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->unique(['facility_id', 'fiscal_year']);
            });
        }

        Schema::table('facilities', function (Blueprint $table) {
            if (!Schema::hasColumn('facilities', 'saudi_ownership_pct')) {
                // نسبة ملكية السعوديين والخليجيين — الزكاة على هذه الحصة فقط
                $table->decimal('saudi_ownership_pct', 6, 3)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_assessments');
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn('saudi_ownership_pct');
        });
    }
};

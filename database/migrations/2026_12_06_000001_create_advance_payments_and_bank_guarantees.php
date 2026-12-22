<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saudi contracting practice:
 *  - Advance payment (الدفعة المقدمة) on an execution contract: a % of the contract value with
 *    an optional ceiling, recovered gradually from each client payment certificate. It is a
 *    liability (2130 "دفعات مقدمة من العملاء") until recovered, never revenue on receipt.
 *  - Bank guarantees (الضمانات البنكية): bid (ابتدائي), performance (نهائي), advance payment
 *    (ضمان الدفعة المقدمة) and retention — with amount, rate, bank, issue/expiry, release and claim.
 * Translatable text (bank, beneficiary, subject, notes) lives in bank_guarantee_translations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            if (!Schema::hasColumn('contracts', 'advance_rate')) {
                $table->decimal('advance_rate', 5, 2)->nullable()->after('deposit_amount');          // % of contract value
                $table->decimal('advance_cap', 14, 2)->nullable()->after('advance_rate');             // ceiling in SAR
                $table->decimal('advance_recovery_rate', 5, 2)->nullable()->after('advance_cap');     // % deducted from each certificate
            }
        });

        Schema::table('payment_certificates', function (Blueprint $table) {
            if (!Schema::hasColumn('payment_certificates', 'advance_recovery')) {
                $table->decimal('advance_recovery', 14, 2)->default(0)->after('retention_amount');
            }
        });

        Schema::create('bank_guarantees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('type', 30);                                   // bid | performance | advance_payment | retention | other
            $table->unsignedBigInteger('product_id')->nullable()->index(); // project
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->string('tender_reference', 100)->nullable();           // e.g. Etimad tender number (bid bonds)
            $table->string('guarantee_number', 100)->nullable();           // the bank's reference
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('rate', 5, 2)->nullable();                     // % of base_amount
            $table->decimal('base_amount', 14, 2)->nullable();             // bid / contract / advance value
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->string('status', 20)->default('active');               // active | released | claimed
            $table->decimal('cash_margin', 14, 2)->default(0);             // غطاء نقدي held by the bank
            $table->decimal('commission', 14, 2)->default(0);              // bank commission paid
            $table->timestamp('released_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->json('history')->nullable();                           // extend / reduce / release / claim log
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('bank_guarantee_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_guarantee_id')->constrained('bank_guarantees')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('bank_name');
            $table->string('beneficiary')->nullable();
            $table->string('subject', 500)->nullable();                    // tender / project title as written on the guarantee
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['bank_guarantee_id', 'locale']);
        });

        \App\Support\FacilityAccess::ensureCatalog();
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_guarantee_translations');
        Schema::dropIfExists('bank_guarantees');
        Schema::table('payment_certificates', fn (Blueprint $t) => $t->dropColumn('advance_recovery'));
        Schema::table('contracts', fn (Blueprint $t) => $t->dropColumn(['advance_rate', 'advance_cap', 'advance_recovery_rate']));
    }
};

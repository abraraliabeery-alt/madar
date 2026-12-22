<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting controls: bank reconciliation, receipt/payment vouchers with
 * gap-free sequential numbers, and VAT returns (ZATCA form) snapshots.
 * Translatable text lives in *_translations tables (app convention).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Bank reconciliation (التسوية البنكية)
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('account_id')->index();          // chart_of_accounts: the bank / cash account
            $table->date('statement_date');
            $table->decimal('statement_balance', 14, 2);                 // closing balance on the bank statement
            $table->decimal('book_balance', 14, 2)->default(0);          // ledger balance at statement date
            $table->decimal('cleared_balance', 14, 2)->default(0);       // opening reconciled + ticked entries
            $table->string('status', 20)->default('draft');             // draft | completed
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::table('accounting_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_reconciliation_id')->nullable()->index()->after('reversal_reason');
            $table->timestamp('reconciled_at')->nullable()->after('bank_reconciliation_id');
        });

        // ---- Receipt / payment vouchers (سندات القبض والصرف)
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('kind', 10);                                  // receipt | payment
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('seq');                              // gap-free per facility + kind + year
            $table->string('number', 30);                                // RV-2026-0001 / PV-2026-0001
            $table->date('voucher_date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->default('cash');               // cash | bank_transfer | check | card
            $table->string('reference', 100)->nullable();                // check / transfer no.
            $table->unsignedBigInteger('cash_account_id');               // 1100 cash or 1200 bank
            $table->unsignedBigInteger('counter_account_id')->nullable(); // the other side (manual vouchers)
            $table->unsignedBigInteger('payment_id')->nullable()->index(); // document for an existing payment (no new entries)
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->unsignedBigInteger('product_id')->nullable()->index(); // project
            $table->string('status', 20)->default('posted');             // posted | void
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'kind', 'year', 'seq']);
        });
        Schema::create('voucher_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('party_name')->nullable();                    // received from / paid to
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['voucher_id', 'locale']);
        });

        // ---- VAT returns (إقرار ضريبة القيمة المضافة)
        Schema::create('vat_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->json('figures');                                     // ZATCA boxes snapshot
            $table->decimal('net_vat', 14, 2)->default(0);
            $table->string('status', 20)->default('filed');              // filed
            $table->timestamp('filed_at')->nullable();
            $table->string('zatca_reference', 100)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'period_from', 'period_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_returns');
        Schema::dropIfExists('voucher_translations');
        Schema::dropIfExists('vouchers');
        Schema::table('accounting_entries', function (Blueprint $table) {
            $table->dropColumn(['bank_reconciliation_id', 'reconciled_at']);
        });
        Schema::dropIfExists('bank_reconciliations');
    }
};

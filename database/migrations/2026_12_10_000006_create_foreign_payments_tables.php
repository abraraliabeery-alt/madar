<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments to non-residents and imports: withholding tax (ضريبة الاستقطاع) and VAT on imports —
 * reverse charge on imported services (VAT return box 9) or VAT paid at customs (box 8).
 * withholding_tax_rates holds a company's own rate per payment type (defaults in config).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('withholding_tax_rates')) {
            Schema::create('withholding_tax_rates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->string('payment_type', 40);
                $table->decimal('rate', 6, 4);
                $table->timestamps();
                $table->unique(['facility_id', 'payment_type']);
            });
        }

        if (!Schema::hasTable('foreign_payments')) {
            Schema::create('foreign_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->date('payment_date');
                $table->string('payee_name');
                $table->string('payee_country', 2)->nullable();
                $table->string('reference')->nullable();
                $table->string('payment_type', 40);
                $table->decimal('gross_amount', 18, 2);
                $table->decimal('wht_rate', 6, 4)->default(0);
                $table->decimal('wht_amount', 18, 2)->default(0);
                $table->decimal('net_paid', 18, 2);
                $table->string('vat_treatment', 20)->default('none'); // none | reverse_charge | import_customs
                $table->decimal('vat_base', 18, 2)->default(0);
                $table->decimal('vat_amount', 18, 2)->default(0);
                $table->foreignId('expense_account_id')->constrained('chart_of_accounts');
                $table->foreignId('paid_from_account_id')->constrained('chart_of_accounts');
                $table->foreignId('cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete();
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->foreignId('wht_settlement_journal_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->string('status', 20)->default('posted'); // posted | reversed
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['facility_id', 'payment_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('foreign_payments');
        Schema::dropIfExists('withholding_tax_rates');
    }
};
